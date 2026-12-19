<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Rashev\CommercePHP\Base\AbstractReview;

/**
 * Concrete Review model (table `reviews`, shared by all sites).
 *
 * Rules (see documents/SYSTEM_SUMMARY.md section 22):
 * - rating 1-5 is mandatory, text is optional (max 2000 characters);
 * - one review per registered customer and product (reviewer_key 'c:<id>');
 * - every new or edited review waits for an administrator (approved = 0);
 * - `visible = 0` hides a review again (reversible), `deleted_at` is a soft delete;
 * - public = approved = 1 AND visible = 1 AND deleted_at IS NULL;
 * - `text` is the original; `text_bg` / `text_en` hold the translations made at approval
 *   (`lang` = language of the original), both are dropped when the text is edited;
 * - "bought" = an order that is not cancelled AND is shipped or paid;
 * - who may review is decided by the caller with
 *   {@see SystemSetting_CC::reviewsBuyersOnly_CC()} and passed as $requirePurchase.
 *
 * Only registered customers are handled here; guest reviews (reviewer_key 'e:<hash>')
 * come with the guest checkout. All DATETIME values are stored in UTC.
 *
 * Bootstrap: Review::setConnection($pdo);
 */
class Review extends AbstractReview
{
    private const TABLE = 'reviews';

    public const TEXT_MAX_LENGTH = 2000;

    private static ?PDO $connection = null;

    protected ?int $orderItemId = null;

    protected string $displayName = '';

    /** Language code of the original text (null until translated). */
    protected ?string $lang = null;

    protected ?string $textBg = null;

    protected ?string $textEn = null;

    protected ?DateTimeImmutable $translatedAt = null;


    /* ============================================================
     * CONNECTION
     * ============================================================ */

    public static function setConnection(PDO $connection): void
    {
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        self::$connection = $connection;
    }

    private static function getConnection(): PDO
    {
        if (self::$connection === null) {
            throw new RuntimeException('Review::setConnection() has not been called.');
        }

        return self::$connection;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }


    /* ============================================================
     * GETTERS (extra to the abstract class)
     * ============================================================ */

    public function getOrderItemId(): ?int
    {
        return $this->orderItemId;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function getLang_CC(): ?string
    {
        return $this->lang;
    }

    public function getTextBg_CC(): ?string
    {
        return $this->textBg;
    }

    public function getTextEn_CC(): ?string
    {
        return $this->textEn;
    }

    public function getTranslatedAt_CC(): ?DateTimeImmutable
    {
        return $this->translatedAt;
    }


    /* ============================================================
     * CREATE / UPDATE
     * ============================================================ */

    /**
     * Creates a review of a registered customer. It starts unapproved.
     *
     * @throws InvalidArgumentException invalid rating / text / missing display name
     * @throws RuntimeException         not a buyer (when required), already reviewed, unknown customer or product
     */
    public static function create(
        int $customerId,
        int $productId,
        int $rating,
        string $text,
        ?string $title = null,
        bool $requirePurchase = true
    ): static {
        $text = self::validate($rating, $text);
        $pdo = self::getConnection();

        $stmt = $pdo->prepare(
            'SELECT display_name FROM customers WHERE id = :id AND active = 1 AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $customerId]);
        $displayName = $stmt->fetchColumn();
        if ($displayName === false) {
            throw new RuntimeException('Клиентът не е намерен.');
        }
        $displayName = trim((string) $displayName);
        if ($displayName === '') {
            throw new InvalidArgumentException('Необходимо е публично име.');
        }

        $stmt = $pdo->prepare('SELECT 1 FROM items_main WHERE id = :id');
        $stmt->execute([':id' => $productId]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('Продуктът не е намерен.');
        }

        if (self::exists($customerId, $productId)) {
            throw new RuntimeException('Вече сте написали ревю за този продукт.');
        }

        $orderItemId = self::findPurchasedOrderItemId_CC($customerId, $productId);
        if ($requirePurchase && $orderItemId === null) {
            throw new RuntimeException('Само клиенти, купили този продукт, могат да напишат ревю.');
        }

        $now = self::now();
        $stmt = $pdo->prepare(
            'INSERT INTO ' . self::TABLE . '
                (product_id, order_item_id, customer_id, reviewer_key, rating, title, text, display_name,
                 verified_purchase, approved, visible, created_at, updated_at)
             VALUES
                (:product_id, :order_item_id, :customer_id, :reviewer_key, :rating, :title, :text, :display_name,
                 :verified, 0, 1, :now, :now2)'
        );

        try {
            $stmt->execute([
                ':product_id'    => $productId,
                ':order_item_id' => $orderItemId,
                ':customer_id'   => $customerId,
                ':reviewer_key'  => 'c:' . $customerId,
                ':rating'        => $rating,
                ':title'         => $title,
                ':text'          => $text === '' ? null : $text,
                ':display_name'  => $displayName,
                ':verified'      => $orderItemId !== null ? 1 : 0,
                ':now'           => $now,
                ':now2'          => $now,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                // Unique (product_id, reviewer_key): a double click or a parallel request
                throw new RuntimeException('Вече сте написали ревю за този продукт.', 0, $e);
            }
            throw $e;
        }

        $review = self::findById((int) $pdo->lastInsertId());
        if ($review === null) {
            throw new RuntimeException('Ревюто не можа да бъде записано.');
        }

        return $review;
    }

    /**
     * Customer edits own review. The review goes back to moderation (approved = 0).
     * A hidden review can not be edited. A changed text drops the old translations,
     * a change of the rating only keeps them.
     */
    public function update(int $rating, string $text, ?string $title = null): bool
    {
        $text = self::validate($rating, $text);
        $now = self::now();
        // Browsers send CRLF, so line endings are ignored in the comparison
        $textChanged = str_replace("\r\n", "\n", $text) !== str_replace("\r\n", "\n", trim($this->text));
        $dropTranslations = $textChanged
            ? ', lang = NULL, text_bg = NULL, text_en = NULL, translated_at = NULL'
            : '';

        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . '
             SET rating = :rating, title = :title, text = :text,
                 approved = 0, approved_at = NULL, updated_at = :now' . $dropTranslations . '
             WHERE id = :id AND deleted_at IS NULL AND visible = 1'
        );
        $stmt->execute([
            ':rating' => $rating,
            ':title'  => $title,
            ':text'   => $text === '' ? null : $text,
            ':now'    => $now,
            ':id'     => $this->id,
        ]);

        if ($this->visible && !$this->isDeleted()) {
            $this->rating = $rating;
            $this->title = $title;
            $this->text = $text;
            $this->approved = false;
            $this->approvedAt = null;
            if ($textChanged) {
                $this->lang = null;
                $this->textBg = null;
                $this->textEn = null;
                $this->translatedAt = null;
            }

            return true;
        }

        return false;
    }

    /**
     * Stores the translations of the current text. The column of the original language
     * always gets an exact copy of `text`, whatever was passed for it.
     * Returns false when nothing was stored (no text, or the text was changed meanwhile).
     *
     * @throws InvalidArgumentException invalid language code or a missing translation
     */
    public function saveTranslation_CC(string $lang, string $textBg, string $textEn): bool
    {
        $lang = strtolower(trim($lang));
        if (preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang) !== 1) {
            throw new InvalidArgumentException('Invalid language code.');
        }
        if ($this->text === '') {
            return false;
        }

        $textBg = $lang === 'bg' ? $this->text : trim($textBg);
        $textEn = $lang === 'en' ? $this->text : trim($textEn);
        if ($textBg === '' || $textEn === '') {
            throw new InvalidArgumentException('A translation is empty.');
        }

        $now = self::now();
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . '
             SET lang = :lang, text_bg = :text_bg, text_en = :text_en, translated_at = :now
             WHERE id = :id AND deleted_at IS NULL AND text = :original'
        );
        $stmt->execute([
            ':lang'     => $lang,
            ':text_bg'  => $textBg,
            ':text_en'  => $textEn,
            ':now'      => $now,
            ':id'       => $this->id,
            ':original' => $this->text,
        ]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->lang = $lang;
        $this->textBg = $textBg;
        $this->textEn = $textEn;
        $this->translatedAt = self::parseDate($now);

        return true;
    }

    /**
     * @return string trimmed text
     */
    private static function validate(int $rating, string $text): string
    {
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Оценката трябва да е от 1 до 5.');
        }

        $text = trim($text);
        if (mb_strlen($text) > self::TEXT_MAX_LENGTH) {
            throw new InvalidArgumentException('Текстът е твърде дълъг (до ' . self::TEXT_MAX_LENGTH . ' знака).');
        }

        return $text;
    }


    /* ============================================================
     * MODERATION (one conditional UPDATE each, safe against double clicks)
     * ============================================================ */

    private function change(string $set, string $where): bool
    {
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET ' . $set . ', updated_at = :now WHERE id = :id AND ' . $where
        );
        $stmt->execute([':now' => self::now(), ':id' => $this->id]);

        return $stmt->rowCount() === 1;
    }

    public function approve(): bool
    {
        $now = self::now();
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . '
             SET approved = 1, approved_at = :approved_at, updated_at = :now
             WHERE id = :id AND approved = 0 AND visible = 1 AND deleted_at IS NULL'
        );
        $stmt->execute([':approved_at' => $now, ':now' => $now, ':id' => $this->id]);

        return $stmt->rowCount() === 1;
    }

    public function unapprove(): bool
    {
        return $this->change('approved = 0, approved_at = NULL', 'approved = 1 AND deleted_at IS NULL');
    }

    public function hide(): bool
    {
        return $this->change('visible = 0', 'visible = 1 AND deleted_at IS NULL');
    }

    public function show(): bool
    {
        return $this->change('visible = 1', 'visible = 0 AND deleted_at IS NULL');
    }


    /* ============================================================
     * SOFT DELETE
     * ============================================================ */

    public function delete(): bool
    {
        $now = self::now();
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET deleted_at = :deleted_at, updated_at = :now
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':deleted_at' => $now, ':now' => $now, ':id' => $this->id]);

        return $stmt->rowCount() === 1;
    }

    public function restore(): bool
    {
        return $this->change('deleted_at = NULL', 'deleted_at IS NOT NULL');
    }


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    /** An active (not soft-deleted) review, also when it is hidden or not approved yet. */
    public static function findById(int $id): ?static
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : self::hydrate($row);
    }

    /** The customer's own review of the product (also hidden or unapproved), if any. */
    public static function findByCustomerProduct_CC(int $customerId, int $productId): ?static
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . '
             WHERE product_id = :product_id AND reviewer_key = :key AND deleted_at IS NULL'
        );
        $stmt->execute([':product_id' => $productId, ':key' => 'c:' . $customerId]);
        $row = $stmt->fetch();

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * Public reviews of a product (approved, visible, not deleted), newest first.
     *
     * @return static[]
     */
    public static function getByProduct(int $productId, int $limit = 20, int $offset = 0): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . '
             WHERE product_id = :product_id AND approved = 1 AND visible = 1 AND deleted_at IS NULL
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): static => self::hydrate($row), $stmt->fetchAll());
    }

    /**
     * Public reviews that have a written text, as plain arrays for the product page
     * (display_name, rating, text, lang, text_bg, text_en, created_at, verified_purchase), newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getPublicTexts_CC(int $productId, int $limit = 6): array
    {
        $stmt = self::getConnection()->prepare(
            "SELECT display_name, rating, text, lang, text_bg, text_en, verified_purchase, created_at
             FROM " . self::TABLE . "
             WHERE product_id = :product_id AND approved = 1 AND visible = 1 AND deleted_at IS NULL
               AND text IS NOT NULL AND text <> ''
             ORDER BY created_at DESC, id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @return static[]
     */
    public static function getByCustomer(int $customerId, int $limit = 20, int $offset = 0): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . '
             WHERE reviewer_key = :key AND deleted_at IS NULL
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':key', 'c:' . $customerId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): static => self::hydrate($row), $stmt->fetchAll());
    }

    /** Soft-deleted rows count too: they still occupy the unique (product, reviewer) key. */
    public static function exists(int $customerId, int $productId): bool
    {
        $stmt = self::getConnection()->prepare(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE product_id = :product_id AND reviewer_key = :key LIMIT 1'
        );
        $stmt->execute([':product_id' => $productId, ':key' => 'c:' . $customerId]);

        return $stmt->fetchColumn() !== false;
    }


    /* ============================================================
     * PURCHASE VERIFICATION
     * ============================================================ */

    /**
     * order_items.id of the customer's latest purchase of the product (orders that are
     * not cancelled and are shipped or paid), or null when there is no such order.
     */
    public static function findPurchasedOrderItemId_CC(int $customerId, int $productId): ?int
    {
        $stmt = self::getConnection()->prepare(
            "SELECT oi.id
             FROM order_items AS oi
             INNER JOIN orders AS o ON o.id = oi.order_id
             WHERE o.customer_id = :customer_id AND oi.product_id = :product_id
               AND o.cancelled_at IS NULL AND o.status <> 'cancelled'
               AND (o.shipped_at IS NOT NULL OR o.paid_at IS NOT NULL)
             ORDER BY o.created_at DESC, oi.id DESC
             LIMIT 1"
        );
        $stmt->execute([':customer_id' => $customerId, ':product_id' => $productId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public static function customerHasPurchasedProduct(int $customerId, int $productId): bool
    {
        return self::findPurchasedOrderItemId_CC($customerId, $productId) !== null;
    }

    /**
     * Checks the purchase again (at approval the order may be shipped, paid or cancelled
     * since the review was written) and stores the result. Returns "verified purchase".
     */
    public function refreshVerifiedPurchase_CC(): bool
    {
        if ($this->customerId <= 0) {
            return $this->verifiedPurchase;
        }

        $orderItemId = self::findPurchasedOrderItemId_CC($this->customerId, $this->productId);
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . '
             SET order_item_id = :order_item_id, verified_purchase = :verified
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':order_item_id' => $orderItemId,
            ':verified'      => $orderItemId !== null ? 1 : 0,
            ':id'            => $this->id,
        ]);

        $this->orderItemId = $orderItemId;
        $this->verifiedPurchase = $orderItemId !== null;

        return $this->verifiedPurchase;
    }


    /* ============================================================
     * PRODUCT RATING STATISTICS (public reviews only)
     * ============================================================ */

    /**
     * @return array{count: int, average: float, distribution: array<int, int>} distribution: stars 1..5 => number
     */
    public static function getStats_CC(int $productId): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT rating, COUNT(*) AS cnt
             FROM ' . self::TABLE . '
             WHERE product_id = :product_id AND approved = 1 AND visible = 1 AND deleted_at IS NULL
             GROUP BY rating'
        );
        $stmt->execute([':product_id' => $productId]);

        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $count = 0;
        $sum = 0;
        foreach ($stmt->fetchAll() as $row) {
            $stars = (int) $row['rating'];
            $cnt = (int) $row['cnt'];
            $distribution[$stars] = $cnt;
            $count += $cnt;
            $sum += $stars * $cnt;
        }

        return [
            'count'        => $count,
            'average'      => $count > 0 ? round($sum / $count, 1) : 0.0,
            'distribution' => $distribution,
        ];
    }

    public static function getAverageRating(int $productId): float
    {
        return self::getStats_CC($productId)['average'];
    }

    public static function countByProduct(int $productId): int
    {
        return self::getStats_CC($productId)['count'];
    }


    /* ============================================================
     * WMS MODERATION LIST
     * ============================================================ */

    /**
     * WMS dashboard: reviews written in [$fromUtc, $toUtc) (UTC "Y-m-d H:i:s") and all reviews that wait
     * for approval (same rule as the "pending" list of review.php).
     *
     * @return array{today_count: int, pending_count: int}
     */
    public static function dashboardCounts_CC(string $fromUtc, string $toUtc): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT COUNT(*) FROM ' . self::TABLE . '
             WHERE created_at >= :from AND created_at < :to AND deleted_at IS NULL'
        );
        $stmt->execute([':from' => $fromUtc, ':to' => $toUtc]);

        return [
            'today_count'   => (int) $stmt->fetchColumn(),
            'pending_count' => self::countAdmin_CC('pending'),
        ];
    }

    /** state: 'pending' (default) | 'approved' | 'hidden' */
    private static function adminWhere_CC(string $state): string
    {
        return match ($state) {
            'approved' => 'r.approved = 1 AND r.visible = 1 AND r.deleted_at IS NULL',
            'hidden'   => 'r.visible = 0 AND r.deleted_at IS NULL',
            default    => 'r.approved = 0 AND r.visible = 1 AND r.deleted_at IS NULL',
        };
    }

    /**
     * One page of reviews for the WMS list, OLDEST first (the first one that arrived is on top).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchAdmin_CC(string $state, int $limit, int $offset): array
    {
        $stmt = self::getConnection()->prepare(
            "SELECT r.id, r.product_id, r.rating, r.title, r.text, r.display_name, r.verified_purchase,
                    r.approved, r.visible, r.created_at, r.updated_at, r.lang, r.text_bg, r.text_en, r.translated_at,
                    it.name AS product_name,
                    it.url AS product_url, m.slug_en AS category_slug,
                    (SELECT f.file_name FROM files AS f
                      WHERE f.id_items = r.product_id AND f.application = 'miniPic' LIMIT 1) AS mini_pic
             FROM " . self::TABLE . " AS r
             LEFT JOIN item_translations AS it ON it.item_id = r.product_id AND it.lang = 'en'
             LEFT JOIN items_main AS im ON im.id = r.product_id
             LEFT JOIN menu AS m ON m.id = im.category
             WHERE " . self::adminWhere_CC($state) . "
             ORDER BY r.created_at ASC, r.id ASC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Public path of the product page (English site): "/<category slug>/<product url>", or ''
     * when the row has no category or url. Takes a row of searchAdmin_CC() / getByCustomerAdmin_CC().
     *
     * @param array<string, mixed> $row
     */
    public static function productPublicPath_CC(array $row): string
    {
        $category = trim((string) ($row['category_slug'] ?? ''));
        $url = trim((string) ($row['product_url'] ?? ''));

        return ($category !== '' && $url !== '') ? '/' . rawurlencode($category) . '/' . $url : '';
    }

    /**
     * WMS customer page: ALL reviews of one customer (not deleted, hidden and waiting ones included),
     * newest first, with the product name and the small picture file name of the product.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getByCustomerAdmin_CC(int $customerId): array
    {
        $stmt = self::getConnection()->prepare(
            "SELECT r.id, r.product_id, r.rating, r.title, r.text, r.verified_purchase,
                    r.approved, r.visible, r.created_at, r.lang, r.text_bg, r.text_en, r.translated_at,
                    it.name AS product_name,
                    it.url AS product_url, m.slug_en AS category_slug,
                    (SELECT f.file_name FROM files AS f
                      WHERE f.id_items = r.product_id AND f.application = 'miniPic' LIMIT 1) AS mini_pic
             FROM " . self::TABLE . " AS r
             LEFT JOIN item_translations AS it ON it.item_id = r.product_id AND it.lang = 'en'
             LEFT JOIN items_main AS im ON im.id = r.product_id
             LEFT JOIN menu AS m ON m.id = im.category
             WHERE r.customer_id = :customer_id AND r.deleted_at IS NULL
             ORDER BY r.created_at DESC, r.id DESC"
        );
        $stmt->execute([':customer_id' => $customerId]);

        return $stmt->fetchAll();
    }

    /**
     * WMS customers list: number of (not deleted) reviews per customer for the given ids.
     *
     * @param int[] $customerIds
     * @return array<int, int> customer id => number (customers without reviews are missing)
     */
    public static function countsByCustomers_CC(array $customerIds): array
    {
        $customerIds = array_values(array_unique(array_map('intval', $customerIds)));
        if ($customerIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($customerIds), '?'));
        $stmt = self::getConnection()->prepare(
            'SELECT customer_id, COUNT(*) AS cnt FROM ' . self::TABLE . '
             WHERE deleted_at IS NULL AND customer_id IN (' . $marks . ')
             GROUP BY customer_id'
        );
        $stmt->execute($customerIds);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['customer_id']] = (int) $row['cnt'];
        }

        return $counts;
    }

    public static function countAdmin_CC(string $state): int
    {
        $stmt = self::getConnection()->query(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' AS r WHERE ' . self::adminWhere_CC($state)
        );

        return (int) $stmt->fetchColumn();
    }


    /* ============================================================
     * HYDRATION
     * ============================================================ */

    private static function parseDate(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): static
    {
        $review = new static();
        $review->id = (int) $row['id'];
        $review->customerId = (int) ($row['customer_id'] ?? 0);
        $review->productId = (int) $row['product_id'];
        $review->orderItemId = $row['order_item_id'] === null ? null : (int) $row['order_item_id'];
        $review->rating = (int) $row['rating'];
        $review->title = $row['title'] === null ? null : (string) $row['title'];
        $review->text = (string) ($row['text'] ?? '');
        $review->displayName = (string) $row['display_name'];
        $review->lang = isset($row['lang']) ? (string) $row['lang'] : null;
        $review->textBg = isset($row['text_bg']) ? (string) $row['text_bg'] : null;
        $review->textEn = isset($row['text_en']) ? (string) $row['text_en'] : null;
        $review->translatedAt = self::parseDate($row['translated_at'] ?? null);
        $review->approved = (bool) (int) $row['approved'];
        $review->visible = (bool) (int) $row['visible'];
        $review->verifiedPurchase = (bool) (int) $row['verified_purchase'];
        $review->createdAt = self::parseDate($row['created_at']);
        $review->updatedAt = self::parseDate($row['updated_at']);
        $review->approvedAt = self::parseDate($row['approved_at'] ?? null);
        $review->deletedAt = self::parseDate($row['deleted_at'] ?? null);

        return $review;
    }
}

<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use Rashev\CommercePHP\Base\AbstractCustomerAddress;

/**
 * A delivery address in the address book of a Customer (table `customer_addresses`).
 * The first address of a Customer becomes the default one; there is never more than one default address.
 * An address is never really deleted: delete() hides it (soft delete, column deleted_at).
 */
class CustomerAddress_CC extends AbstractCustomerAddress
{
    public const FIELDS = [
        'first_name', 'last_name', 'phone', 'country_code', 'city', 'region',
        'postcode', 'address_line1', 'address_line2', 'label',
    ];

    public function loadById_CC(int $id, int $customerId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM customer_addresses WHERE id = ? AND customer_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$id, $customerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $this->id = null;

            return false;
        }
        $this->hydrate_CC($row);

        return true;
    }

    public function create_CC(int $customerId, array $data): bool
    {
        $columns = implode(', ', self::FIELDS);
        $marks = implode(', ', array_fill(0, count(self::FIELDS), '?'));
        $isDefault = $this->getByCustomer_CC($customerId) === [] ? 1 : 0;
        $now = $this->now_CC();

        $stmt = $this->pdo->prepare(
            "INSERT INTO customer_addresses (customer_id, {$columns}, is_default_shipping, created_at, updated_at)
             VALUES (?, {$marks}, ?, ?, ?)"
        );
        $stmt->execute([$customerId, ...$this->values_CC($data), $isDefault, $now, $now]);

        return $this->loadById_CC((int) $this->pdo->lastInsertId(), $customerId);
    }

    public function update_CC(array $data): bool
    {
        $this->requireLoaded();

        $set = implode(' = ?, ', self::FIELDS) . ' = ?';
        $stmt = $this->pdo->prepare(
            "UPDATE customer_addresses SET {$set}, updated_at = ? WHERE id = ? AND customer_id = ?"
        );
        $stmt->execute([...$this->values_CC($data), $this->now_CC(), $this->id, $this->customerId]);

        return $this->loadById_CC($this->id, $this->customerId);
    }

    public function getByCustomer_CC(int $customerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM customer_addresses WHERE customer_id = ? AND deleted_at IS NULL
             ORDER BY is_default_shipping DESC, id DESC'
        );
        $stmt->execute([$customerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function exists_CC(int $customerId, array $data): bool
    {
        // "<=>" also matches NULL with NULL; the label does not make an address different
        $fields = array_values(array_diff(self::FIELDS, ['label']));
        $where = implode(' <=> ? AND ', $fields) . ' <=> ?';
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM customer_addresses WHERE customer_id = ? AND deleted_at IS NULL AND {$where} LIMIT 1"
        );
        $stmt->execute([$customerId, ...array_map(static fn (string $f) => $data[$f] ?? null, $fields)]);

        return $stmt->fetchColumn() !== false;
    }

    public function setAsDefaultShipping(): bool
    {
        $this->requireLoaded();

        // One statement: the chosen address gets 1, every other address of the customer gets 0
        $stmt = $this->pdo->prepare(
            'UPDATE customer_addresses SET is_default_shipping = (id = ?)
             WHERE customer_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$this->id, $this->customerId]);
        $this->defaultShipping = true;

        return true;
    }

    /**
     * Soft delete: the address is hidden (deleted_at), the row stays. A hidden address is never the default; when the
     * default address is hidden, the newest address that is left becomes the default one.
     */
    public function delete(): bool
    {
        $this->requireLoaded();

        $wasDefault = $this->defaultShipping;
        $now = $this->now_CC();

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                'UPDATE customer_addresses SET deleted_at = ?, is_default_shipping = 0, updated_at = ?
                 WHERE id = ? AND customer_id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([$now, $now, $this->id, $this->customerId]);
            $deleted = $stmt->rowCount() === 1;

            if ($deleted && $wasDefault) {
                $this->pdo->prepare(
                    'UPDATE customer_addresses SET is_default_shipping = 1
                     WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1'
                )->execute([$this->customerId]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('CustomerAddress_CC::delete failed: ' . $e->getMessage());

            return false;
        }

        $this->id = null;

        return $deleted;
    }

    private function values_CC(array $data): array
    {
        return array_map(static fn (string $field) => $data[$field] ?? null, self::FIELDS);
    }

    private function hydrate_CC(array $row): void
    {
        $utc = new DateTimeZone('UTC');

        $this->id = (int) $row['id'];
        $this->customerId = (int) $row['customer_id'];
        $this->firstName = $row['first_name'];
        $this->lastName = $row['last_name'];
        $this->phone = $row['phone'];
        $this->countryCode = $row['country_code'];
        $this->city = $row['city'];
        $this->region = $row['region'];
        $this->postcode = $row['postcode'];
        $this->addressLine1 = $row['address_line1'];
        $this->addressLine2 = $row['address_line2'];
        $this->label = $row['label'];
        $this->defaultShipping = (bool) $row['is_default_shipping'];
        $this->createdAt = new DateTimeImmutable($row['created_at'], $utc);
        $this->updatedAt = new DateTimeImmutable($row['updated_at'], $utc);
    }

    private function now_CC(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function requireLoaded(): void
    {
        if ($this->id === null) {
            throw new LogicException('CustomerAddress_CC is not loaded.');
        }
    }
}

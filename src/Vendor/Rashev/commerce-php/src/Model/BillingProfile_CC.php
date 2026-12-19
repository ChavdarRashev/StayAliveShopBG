<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use Rashev\CommercePHP\Base\AbstractBillingProfile;

/**
 * Invoice data of a Customer, person or company (table `billing_profiles`).
 * Deleted profiles are only marked (deleted_at). The first profile becomes the default one.
 */
class BillingProfile_CC extends AbstractBillingProfile
{
    public const FIELDS = [
        'type', 'first_name', 'last_name', 'company_name', 'company_id', 'vat_number', 'contact_person',
        'country_code', 'city', 'region', 'postcode', 'address_line1', 'address_line2', 'email', 'phone', 'label',
    ];

    public function loadById_CC(int $id, int $customerId): bool
    {
        $stmt = $this->pdo->prepare('SELECT * FROM billing_profiles WHERE id = ? AND customer_id = ? AND deleted_at IS NULL');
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
            "INSERT INTO billing_profiles (customer_id, {$columns}, is_default, created_at, updated_at)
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
            "UPDATE billing_profiles SET {$set}, updated_at = ? WHERE id = ? AND customer_id = ?"
        );
        $stmt->execute([...$this->values_CC($data), $this->now_CC(), $this->id, $this->customerId]);

        return $this->loadById_CC($this->id, $this->customerId);
    }

    public function getByCustomer_CC(int $customerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM billing_profiles WHERE customer_id = ? AND deleted_at IS NULL
             ORDER BY is_default DESC, id DESC'
        );
        $stmt->execute([$customerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function exists_CC(int $customerId, array $data): bool
    {
        $fields = array_values(array_diff(self::FIELDS, ['label']));
        $where = implode(' <=> ? AND ', $fields) . ' <=> ?';
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM billing_profiles WHERE customer_id = ? AND deleted_at IS NULL AND {$where} LIMIT 1"
        );
        $stmt->execute([$customerId, ...array_map(static fn (string $f) => $data[$f] ?? null, $fields)]);

        return $stmt->fetchColumn() !== false;
    }

    public function setAsDefault(): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare('UPDATE billing_profiles SET is_default = (id = ?) WHERE customer_id = ?');
        $stmt->execute([$this->id, $this->customerId]);
        $this->default = true;

        return true;
    }

    /**
     * Soft delete: the profile is hidden (deleted_at), the row stays. A hidden profile is never the default; when the
     * default profile is hidden, the newest profile that is left becomes the default one.
     */
    public function delete(): bool
    {
        $this->requireLoaded();

        $wasDefault = $this->default;
        $now = $this->now_CC();

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                'UPDATE billing_profiles SET deleted_at = ?, is_default = 0, updated_at = ?
                 WHERE id = ? AND customer_id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([$now, $now, $this->id, $this->customerId]);
            $deleted = $stmt->rowCount() === 1;

            if ($deleted && $wasDefault) {
                $this->pdo->prepare(
                    'UPDATE billing_profiles SET is_default = 1
                     WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1'
                )->execute([$this->customerId]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('BillingProfile_CC::delete failed: ' . $e->getMessage());

            return false;
        }

        $this->id = null;

        return $deleted;
    }

    public function restore(): bool
    {
        return $this->setDeletedAt_CC(null);
    }

    private function setDeletedAt_CC(?string $deletedAt): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare('UPDATE billing_profiles SET deleted_at = ? WHERE id = ? AND customer_id = ?');
        $stmt->execute([$deletedAt, $this->id, $this->customerId]);

        return $this->loadById_CC($this->id, $this->customerId);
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
        $this->type = $row['type'];
        $this->firstName = $row['first_name'];
        $this->lastName = $row['last_name'];
        $this->companyName = $row['company_name'];
        $this->companyId = $row['company_id'];
        $this->vatNumber = $row['vat_number'];
        $this->contactPerson = $row['contact_person'];
        $this->countryCode = $row['country_code'];
        $this->city = $row['city'];
        $this->region = $row['region'];
        $this->postcode = $row['postcode'];
        $this->addressLine1 = $row['address_line1'];
        $this->addressLine2 = $row['address_line2'];
        $this->email = $row['email'];
        $this->phone = $row['phone'];
        $this->label = $row['label'];
        $this->default = (bool) $row['is_default'];
        $this->createdAt = new DateTimeImmutable($row['created_at'], $utc);
        $this->updatedAt = new DateTimeImmutable($row['updated_at'], $utc);
        $this->deletedAt = $row['deleted_at'] === null ? null : new DateTimeImmutable($row['deleted_at'], $utc);
    }

    private function now_CC(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function requireLoaded(): void
    {
        if ($this->id === null) {
            throw new LogicException('BillingProfile_CC is not loaded.');
        }
    }
}

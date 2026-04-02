<?php

namespace App\Services;

/**
 * Rate Limiting Service for Security
 */
class RateLimitService
{
    private $table;
    private $maxAttempts;
    private $windowSeconds;

    public function __construct()
    {
        global $wpdb;
        $this->table = $wpdb->prefix . 'okhub_rate_limits';
        $this->maxAttempts = \get_option('okhub_jwt_rate_limit_attempts', 5);
        $this->windowSeconds = \get_option('okhub_jwt_rate_limit_window', 300); // 5 minutes

        $this->createTableIfNotExists();
    }

    /**
     * Create rate limiting table if not exists
     */
    private function createTableIfNotExists()
    {
        global $wpdb;

        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$this->table}'") == $this->table;
        if (!$table_exists) {
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE {$this->table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                identifier varchar(255) NOT NULL,
                action varchar(50) NOT NULL,
                attempts int(11) DEFAULT 1,
                first_attempt datetime DEFAULT CURRENT_TIMESTAMP,
                last_attempt datetime DEFAULT CURRENT_TIMESTAMP,
                blocked_until datetime NULL,
                PRIMARY KEY (id),
                UNIQUE KEY identifier_action (identifier, action),
                KEY last_attempt (last_attempt),
                KEY blocked_until (blocked_until)
            ) $charset_collate;";

            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }
    }

    /**
     * Check if action is allowed for identifier
     */
    public function isAllowed($identifier, $action, ?int $maxAttempts = null, ?int $windowSeconds = null)
    {
        global $wpdb;

        $maxAttempts = $maxAttempts ?? $this->maxAttempts;
        $windowSeconds = $windowSeconds ?? $this->windowSeconds;

        // Clean up old records
        $this->cleanupOldRecords($windowSeconds);

        // Use UTC consistently to avoid timezone mismatches between WP/PHP/MySQL
        $nowTs = \current_time('timestamp', true);
        $now = \gmdate('Y-m-d H:i:s', $nowTs);
        $windowStart = \gmdate('Y-m-d H:i:s', $nowTs - $windowSeconds);

        // Check if currently blocked
        $blocked = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE identifier = %s AND action = %s AND blocked_until > %s",
                $identifier,
                $action,
                $now
            )
        );

        if ($blocked) {
            return false;
        }

        // Get current attempt record
        $record = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE identifier = %s AND action = %s",
                $identifier,
                $action
            )
        );

        if (!$record) {
            // First attempt
            $wpdb->insert(
                $this->table,
                [
                    'identifier' => $identifier,
                    'action' => $action,
                    'attempts' => 1,
                    'first_attempt' => $now,
                    'last_attempt' => $now
                ],
                ['%s', '%s', '%d', '%s', '%s']
            );
            return true;
        }

        // Check if within window
        if (strtotime($record->first_attempt) < strtotime($windowStart)) {
            // Reset window
            $wpdb->update(
                $this->table,
                [
                    'attempts' => 1,
                    'first_attempt' => $now,
                    'last_attempt' => $now,
                    'blocked_until' => null
                ],
                ['id' => $record->id],
                ['%d', '%s', '%s', '%s'],
                ['%d']
            );
            return true;
        }

        // Check if max attempts exceeded
        if ($record->attempts >= $maxAttempts) {
            // Block for window duration
            $blockedUntil = \gmdate('Y-m-d H:i:s', $nowTs + $windowSeconds);
            $wpdb->update(
                $this->table,
                [
                    'attempts' => $record->attempts + 1,
                    'last_attempt' => $now,
                    'blocked_until' => $blockedUntil
                ],
                ['id' => $record->id],
                ['%d', '%s', '%s'],
                ['%d']
            );
            return false;
        }

        // Increment attempts
        $wpdb->update(
            $this->table,
            [
                'attempts' => $record->attempts + 1,
                'last_attempt' => $now
            ],
            ['id' => $record->id],
            ['%d', '%s'],
            ['%d']
        );

        return true;
    }

    /**
     * Get remaining attempts for identifier
     */
    public function getRemainingAttempts($identifier, $action)
    {
        global $wpdb;

        $record = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE identifier = %s AND action = %s",
                $identifier,
                $action
            )
        );

        if (!$record) {
            return $this->maxAttempts;
        }

        $nowTs = \current_time('timestamp', true);
        $now = \gmdate('Y-m-d H:i:s', $nowTs);
        $windowStart = \gmdate('Y-m-d H:i:s', $nowTs - $this->windowSeconds);

        // Check if within window
        if (strtotime($record->first_attempt) < strtotime($windowStart)) {
            return $this->maxAttempts;
        }

        return max(0, $this->maxAttempts - $record->attempts);
    }

    /**
     * Get block time remaining for identifier
     */
    public function getBlockTimeRemaining($identifier, $action)
    {
        global $wpdb;

        $nowTs = \current_time('timestamp', true);
        $now = \gmdate('Y-m-d H:i:s', $nowTs);

        $record = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT blocked_until FROM {$this->table} WHERE identifier = %s AND action = %s AND blocked_until > %s",
                $identifier,
                $action,
                $now
            )
        );

        if (!$record) {
            return 0;
        }

        // blocked_until is stored as UTC datetime string
        $blockedUntilTs = strtotime($record->blocked_until . ' UTC');
        return max(0, $blockedUntilTs - $nowTs);
    }

    /**
     * Clean up old records
     */
    private function cleanupOldRecords(int $windowSeconds)
    {
        global $wpdb;

        $nowTs = \current_time('timestamp', true);
        $cutoff = \gmdate('Y-m-d H:i:s', $nowTs - ($windowSeconds * 2));

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->table} WHERE last_attempt < %s",
                $cutoff
            )
        );
    }

    /**
     * Reset attempts for identifier
     */
    public function resetAttempts($identifier, $action)
    {
        global $wpdb;

        return $wpdb->delete(
            $this->table,
            [
                'identifier' => $identifier,
                'action' => $action
            ],
            ['%s', '%s']
        );
    }
}

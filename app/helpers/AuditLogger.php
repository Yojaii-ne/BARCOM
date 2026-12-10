<?php
/**
 * AuditLogger — writes the rows the Superadmin Audit Logs screen reads.
 * Every confidential-case view goes through here, so RA 9262 access is
 * traceable to a person and a time.
 */
class AuditLogger
{
    public static function log(string $action, ?string $entityType = null,
                               ?int $entityId = null, ?string $description = null): void
    {
        try {
            Database::run(
                "INSERT INTO audit_logs (user_id, barangay_id, action, entity_type, entity_id,
                                         description, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    Auth::id(),
                    Auth::barangayId(),
                    $action,
                    $entityType,
                    $entityId,
                    $description,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
                ]
            );
        } catch (Throwable $e) {
            // Auditing must never break the request it is recording.
            if (DEBUG) error_log('Audit write failed: ' . $e->getMessage());
        }
    }

    public static function viewedConfidential(int $complaintId, string $trackingNo): void
    {
        self::log('view_confidential', 'complaints', $complaintId,
                  "Opened confidential case {$trackingNo}");
    }
}

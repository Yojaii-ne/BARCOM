<?php
/**
 * AttachmentStore — saves files posted by the attachment component.
 *
 * The component posts files in attachments[] and their display names in
 * attachment_names, in the same order. Renaming happens in the browser,
 * because a FileList entry cannot be renamed there; the name stored here
 * therefore comes from that list rather than from the upload itself.
 *
 * One class rather than a copy per controller: the Employee and Admin case
 * dialogs post identical fields, and two implementations would drift the
 * moment one of them changed.
 */
class AttachmentStore
{
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const ALLOWED   = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * @param array|null $files      the $_FILES['attachments'] array
     * @param string     $namesJson  the attachment_names field
     * @param int|null   $updateId   the timeline entry these arrived with, so
     *                               the file shows under the update that
     *                               explains it rather than in a loose pile
     * @param bool       $visible    whether the resident may see them
     * @return int how many files were stored
     */
    public function save(int $complaintId, ?array $files, string $namesJson = '[]',
                         ?int $updateId = null, bool $visible = true,
                         ?int $departmentId = null,
                         ?string $docName = null,
                         ?int $pageNumber = null): int
    {
        if (!$files || empty($files['name'][0])) {
            return 0;
        }

        $names = json_decode($namesJson, true);
        if (!is_array($names)) $names = [];

        $dir = UPLOAD_PATH . '/evidence/' . $complaintId;
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $saved = 0;
        foreach ($files['tmp_name'] as $i => $tmp) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;

            // The browser's stated type is not trusted; the file is sniffed.
            $mime = mime_content_type($tmp);
            if (!in_array($mime, self::ALLOWED, true)) continue;
            if (($files['size'][$i] ?? 0) > self::MAX_BYTES) continue;

            $original = basename($files['name'][$i]);
            $shown    = self::safeName($names[$i] ?? $original, $original);

            // Stored under a random name: a display name is not a safe path.
            $ext    = pathinfo($original, PATHINFO_EXTENSION);
            $stored = bin2hex(random_bytes(8)) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);

            if (move_uploaded_file($tmp, $dir . '/' . $stored)) {
                Database::run(
                    "INSERT INTO complaint_evidence
                        (complaint_id, update_id, department_id, doc_name, page_number,
                         file_path, file_name, mime_type, file_size, capture_type,
                         visible_to_resident, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$complaintId, $updateId, $departmentId, $docName, $pageNumber,
                     "evidence/{$complaintId}/{$stored}", $shown, $mime,
                     $files['size'][$i],
                     str_starts_with($original, 'camera-') ? 'camera' : 'upload',
                     $visible ? 1 : 0,
                     Auth::id()]
                );
                $saved++;
            }
        }
        return $saved;
    }

    /**
     * A display name staff and residents will see.
     *
     * Path separators and control characters are stripped, so a renamed file
     * can never describe a path. The extension is kept, or the file will not
     * open for whoever downloads it later.
     */
    public static function safeName(string $wanted, string $original): string
    {
        $wanted = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]/', '', trim($wanted));
        $wanted = preg_replace('/\s+/', ' ', (string) $wanted);

        // Runs of dots are collapsed and leading ones dropped. Stripping the
        // slashes out of "../../etc/passwd" would otherwise leave "....etc",
        // which is not dangerous as a display name but is not a name either.
        $wanted = preg_replace('/\.{2,}/', '.', (string) $wanted);
        $wanted = ltrim((string) $wanted, '. ');

        if ($wanted === '' || $wanted === '.' || $wanted === '..') {
            $wanted = $original;
        }

        $ext = pathinfo($original, PATHINFO_EXTENSION);
        if ($ext !== '' && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $wanted)) {
            $wanted .= '.' . $ext;
        }

        return mb_substr($wanted, 0, 160);
    }
}

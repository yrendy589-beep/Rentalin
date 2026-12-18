<?php
declare(strict_types=1);
/**
 * Encryption Key Rotation Script (Feature 150)
 * Re-encrypts PII columns from old key version to target version.
 */
require_once dirname(__DIR__) . '/backend/config/app.php';

$targetVersion = (int) ($argv[1] ?? 2);
$pdo = db();
$rows = $pdo->query('SELECT id, ktp_encrypted, sim_encrypted, encryption_key_version FROM users WHERE ktp_encrypted IS NOT NULL OR sim_encrypted IS NOT NULL')->fetchAll();

$rotated = 0;
foreach ($rows as $r) {
    if ((int) $r['encryption_key_version'] === $targetVersion) {
        continue;
    }
    $plainKtp = decrypt_pii($r['ktp_encrypted'], (int) $r['encryption_key_version']);
    $plainSim = decrypt_pii($r['sim_encrypted'], (int) $r['encryption_key_version']);
    $newKtp = $plainKtp !== null ? encrypt_pii($plainKtp, $targetVersion) : null;
    $newSim = $plainSim !== null ? encrypt_pii($plainSim, $targetVersion) : null;

    $pdo->prepare('UPDATE users SET ktp_encrypted = ?, sim_encrypted = ?, encryption_key_version = ? WHERE id = ?')
        ->execute([$newKtp, $newSim, $targetVersion, $r['id']]);
    $rotated++;
}
echo "Key rotation to v{$targetVersion} complete. Rows re-encrypted: {$rotated}\n";

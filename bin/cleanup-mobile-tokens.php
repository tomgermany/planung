<?php
declare(strict_types=1);

/**
 * Bereinigt abgelaufene native App-Tokens.
 *
 * Ausschließlich als CLI-Cronjob ausführen, niemals über HTTP erreichbar machen.
 * Pro Aufruf werden höchstens 1.000 Datensätze je Token-Tabelle gelöscht.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Services/MobileAuthService.php';

use App\Config\Database;
use App\Services\MobileAuthService;

try {
    $database = \\App\\Config\\Database::connect();
    $service = new \\App\\Services\\MobileAuthService($database);
    $deleted = ['refresh_tokens' => 0, 'access_tokens' => 0];
    $batches = 0;
    // Höchstens zehn kleine Transaktionen je Lauf; größere Rückstände werden
    // beim nächsten täglichen Lauf weiter abgearbeitet.
    do {
        $batch = $service->cleanupExpiredTokens(1000);
        $deleted['refresh_tokens'] += $batch['refresh_tokens'];
        $deleted['access_tokens'] += $batch['access_tokens'];
        $batches++;
    } while (
        $batches < 10
        && ($batch['refresh_tokens'] === 1000 || $batch['access_tokens'] === 1000)
    );

    // Nur Mengen protokollieren, niemals Token- oder Benutzerinformationen.
    echo json_encode([
        'status' => 'ok',
        'deleted_refresh_tokens' => $deleted['refresh_tokens'],
        'deleted_access_tokens' => $deleted['access_tokens'],
        'batches' => $batches,
        'batch_limit_per_table' => 1000,
        'executed_at_utc' => gmdate(DATE_ATOM),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $exception) {
    error_log('Mobile-Token-Bereinigung fehlgeschlagen: ' . $exception->getMessage());
    fwrite(STDERR, "Mobile-Token-Bereinigung fehlgeschlagen. Details stehen im Server-Log.\n");
    exit(1);
}

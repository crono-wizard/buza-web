<?php

namespace App\Services\Legacy;

use App\Services\Pricing\Money;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;

/**
 * Read-only access to a COPY of the legacy buza.db. The given file is copied to
 * storage/app/legacy and only the copy is opened, with SQLite's read-only flag;
 * the copy is removed by close(). The original is never opened.
 */
final class LegacyDatabase
{
    private function __construct(private PDO $pdo, private string $copy) {}

    public static function open(string $path): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("No se encontró o no se puede leer el archivo: {$path}");
        }

        $directory = storage_path('app/legacy');
        File::ensureDirectoryExists($directory);
        $copy = $directory.'/import-'.bin2hex(random_bytes(6)).'.db';

        if (! copy($path, $copy)) {
            throw new RuntimeException("No se pudo copiar {$path} a {$copy}.");
        }

        try {
            $pdo = new PDO('sqlite:'.$copy, options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ]);
            $pdo->query('SELECT count(*) FROM sqlite_master')->fetchColumn();
        } catch (\PDOException $e) {
            @unlink($copy);

            throw new RuntimeException('El archivo no es una base SQLite válida.', previous: $e);
        }

        return new self($pdo, $copy);
    }

    public function hasTable(string $table): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $statement->execute([$table]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql): array
    {
        return $this->pdo->query($sql)->fetchAll();
    }

    /**
     * Legacy money is REAL: rounded to cents once, here. Null if not a valid
     * non-negative amount.
     */
    public static function money(mixed $value): ?Money
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0) {
            return null;
        }

        return Money::fromCents((int) round((float) $value * 100));
    }

    /** SHA-256 of the copy (identical to the given file), for the activity log. */
    public function sha256(): string
    {
        return hash_file('sha256', $this->copy);
    }

    public function close(): void
    {
        unset($this->pdo);
        @unlink($this->copy);
    }
}

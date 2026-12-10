<?php

namespace App\Imports\Directory;

final class ImportResult
{
    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    public bool $committed = false;

    /** @var list<array{line: int, message: string}> */
    public array $errors = [];

    /** @var list<string> */
    public array $notes = [];

    public function error(int $line, string $message): void
    {
        $this->errors[] = ['line' => $line, 'message' => $message];
    }

    public function note(string $message): void
    {
        $this->notes[] = $message;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function rowsProcessed(): int
    {
        return $this->created + $this->updated + $this->unchanged;
    }
}

<?php

namespace App\Console\Commands;

use App\Imports\Directory\DirectoryImporter;
use App\Imports\Directory\DistrictImporter;
use App\Imports\Directory\PldImporter;
use App\Imports\Directory\SchoolImporter;
use App\Imports\Directory\SportImporter;
use Illuminate\Console\Command;

class ImportDirectoryCommand extends Command
{
    /**
     * Shown in errors, after this many lines the rest are only counted.
     */
    private const MAX_ERRORS_SHOWN = 50;

    /**
     * @var string
     */
    protected $signature = 'directory:import
        {type : districts, schools, sports or plds}
        {file : Path to a .csv or .xlsx file (first sheet, first row = headers)}
        {--commit : Save the changes. Without this flag the import is a dry run.}';

    /**
     * @var string
     */
    protected $description = 'Import directory data (PPD, schools, sports, PLD) from CSV or Excel. Recommended order: districts, schools, sports, plds.';

    public function handle(): int
    {
        $type = (string) $this->argument('type');
        $file = (string) $this->argument('file');
        $commit = (bool) $this->option('commit');

        $importer = $this->importerFor($type);

        if ($importer === null) {
            $this->error("Unknown type [{$type}]. Use one of: districts, schools, sports, plds.");

            return self::INVALID;
        }

        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::INVALID;
        }

        $this->info(($commit ? 'Importing' : 'Dry run of')." {$type} from {$file}");
        $this->line('Required columns: '.implode(', ', $importer->requiredColumns()));
        $this->line('Optional columns: '.implode(', ', $importer->optionalColumns()));
        $this->newLine();

        $result = $importer->import($file, $commit);

        $this->table(['Created', 'Updated', 'Unchanged', 'Errors'], [[
            $result->created, $result->updated, $result->unchanged, count($result->errors),
        ]]);

        foreach ($result->notes as $note) {
            $this->warn($note);
        }

        if ($result->hasErrors()) {
            $this->table(['Row', 'Error'], array_map(
                fn (array $error): array => [$error['line'], $error['message']],
                array_slice($result->errors, 0, self::MAX_ERRORS_SHOWN),
            ));

            if (count($result->errors) > self::MAX_ERRORS_SHOWN) {
                $this->warn('...and '.(count($result->errors) - self::MAX_ERRORS_SHOWN).' more errors.');
            }

            $this->error('Nothing was saved. Fix the errors above and run the import again.');

            return self::FAILURE;
        }

        if ($result->committed) {
            $this->info('Saved.');
        } else {
            $this->info('Dry run only: nothing was saved. Run again with --commit to save.');
        }

        return self::SUCCESS;
    }

    private function importerFor(string $type): ?DirectoryImporter
    {
        return match ($type) {
            'districts', 'ppd' => new DistrictImporter,
            'schools', 'sekolah' => new SchoolImporter,
            'sports', 'sukan' => new SportImporter,
            'plds', 'pld' => new PldImporter,
            default => null,
        };
    }
}

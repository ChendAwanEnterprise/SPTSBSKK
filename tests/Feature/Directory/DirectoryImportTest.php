<?php

namespace Tests\Feature\Directory;

use App\Imports\Directory\DistrictImporter;
use App\Imports\Directory\PldImporter;
use App\Imports\Directory\SchoolImporter;
use App\Imports\Directory\SportImporter;
use App\Imports\Directory\StateResolver;
use App\Models\District;
use App\Models\Pld;
use App\Models\School;
use App\Models\Sport;
use App\Models\State;
use Database\Seeders\StateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class DirectoryImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StateSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_state_seeder_creates_the_16_jpn_and_is_idempotent(): void
    {
        $this->seed(StateSeeder::class);

        $this->assertSame(16, State::count());
    }

    public function test_state_resolver_understands_common_spellings(): void
    {
        $resolver = new StateResolver;
        $kl = State::where('code', 'MY-14')->value('id');

        foreach (['WP Kuala Lumpur', 'W.P. KUALA LUMPUR', 'Kuala Lumpur', 'Wilayah Persekutuan Kuala Lumpur', 'JPN WP Kuala Lumpur', 'MY-14'] as $spelling) {
            $this->assertSame($kl, $resolver->resolve($spelling), $spelling);
        }

        $this->assertSame(State::where('code', 'MY-07')->value('id'), $resolver->resolve('Penang'));
        $this->assertSame(State::where('code', 'MY-05')->value('id'), $resolver->resolve('N. Sembilan'));
        $this->assertNull($resolver->resolve('Singapura'));
    }

    public function test_school_import_is_a_dry_run_unless_committed(): void
    {
        $file = $this->csv(<<<'CSV'
            kod_sekolah,nama_sekolah,negeri,ppd
            JBA0001,SK Taman Universiti,Johor,Johor Bahru
            CSV);

        $result = (new SchoolImporter)->import($file);

        $this->assertSame(1, $result->created);
        $this->assertFalse($result->committed);
        $this->assertSame(0, School::count());
        $this->assertSame(0, District::count());
    }

    public function test_school_import_creates_updates_and_is_idempotent(): void
    {
        $file = $this->csv(<<<'CSV'
            Kod Sekolah,Nama Sekolah,Negeri,PPD,Peringkat,Poskod,Latitud,Longitud
            jba 0001,SK Taman Universiti,Johor,PPD Johor Bahru,Rendah,81300,1.5376,103.6290
            RBA0001,SK Kangar,Perlis,Kangar,Rendah,1000,,
            CSV);

        $result = (new SchoolImporter)->import($file, commit: true);

        $this->assertTrue($result->committed);
        $this->assertSame(2, $result->created);
        $this->assertSame([], $result->errors);
        $this->assertStringContainsString('2 new PPD created', $result->notes[0]);

        $school = School::where('code', 'JBA0001')->firstOrFail();
        $this->assertSame('JOHOR BAHRU', $school->district->name);
        $this->assertSame('rendah', $school->level);
        $this->assertSame('1.5376000', $school->latitude);
        $this->assertSame('01000', School::where('code', 'RBA0001')->value('postcode'));

        // Same file again: nothing changes.
        $again = (new SchoolImporter)->import($file, commit: true);
        $this->assertSame([0, 0, 2], [$again->created, $again->updated, $again->unchanged]);
        $this->assertSame(2, District::count());

        // A renamed school is updated; columns missing from the file are left alone.
        $rename = $this->csv(<<<'CSV'
            kod_sekolah,nama_sekolah,negeri,ppd
            JBA0001,SK Taman Universiti 2,Johor,Johor Bahru
            CSV);
        $updated = (new SchoolImporter)->import($rename, commit: true);

        $this->assertSame(1, $updated->updated);
        $school->refresh();
        $this->assertSame('SK Taman Universiti 2', $school->name);
        $this->assertSame('81300', $school->postcode);
    }

    public function test_school_import_saves_nothing_when_any_row_has_an_error(): void
    {
        $file = $this->csv(<<<'CSV'
            kod_sekolah,nama_sekolah,negeri,ppd,latitud,longitud
            JBA0001,SK Valid,Johor,Johor Bahru,,
            JBA0002,SK Unknown State,Singapura,Woodlands,,
            JBA0001,SK Duplicate,Johor,Johor Bahru,,
            JBA0003,SK Swapped,Johor,Johor Bahru,103.62,1.53
            CSV);

        $result = (new SchoolImporter)->import($file, commit: true);

        $this->assertFalse($result->committed);
        $this->assertSame([3, 4, 5], array_column($result->errors, 'line'));
        $this->assertStringContainsString('Unknown negeri', $result->errors[0]['message']);
        $this->assertStringContainsString('Duplicate kod_sekolah', $result->errors[1]['message']);
        $this->assertStringContainsString('outside Malaysia', $result->errors[2]['message']);
        $this->assertSame(0, School::count());
        $this->assertSame(0, District::count());
    }

    public function test_missing_required_columns_are_reported(): void
    {
        $file = $this->csv(<<<'CSV'
            kod_sekolah,nama_sekolah
            JBA0001,SK Taman Universiti
            CSV);

        $result = (new SchoolImporter)->import($file, commit: true);

        $this->assertSame('Missing required column(s): negeri, ppd.', $result->errors[0]['message']);
    }

    public function test_semicolon_csv_and_xlsx_files_are_supported(): void
    {
        $semicolon = $this->csv("kod_sekolah;nama_sekolah;negeri;ppd\nJBA0001;SK Satu;Johor;Johor Bahru\n");
        $this->assertSame(1, (new SchoolImporter)->import($semicolon, commit: true)->created);

        $xlsx = $this->xlsx([
            ['Kod Sekolah', 'Nama Sekolah', 'Negeri', 'PPD', 'Poskod'],
            ['WBA0001', 'SK Kuala Lumpur', 'W.P. Kuala Lumpur', 'Keramat', 50000],
        ]);
        $result = (new SchoolImporter)->import($xlsx, commit: true);

        $this->assertSame([], $result->errors);
        $this->assertSame('50000', School::where('code', 'WBA0001')->value('postcode'));
    }

    public function test_district_import_treats_ppd_prefix_and_case_as_the_same_district(): void
    {
        $file = $this->csv(<<<'CSV'
            negeri,ppd,kod_ppd
            Johor,PPD Johor Bahru,J01
            Johor,Pejabat Pendidikan Daerah Kota Tinggi,J02
            CSV);
        (new DistrictImporter)->import($file, commit: true);

        $again = $this->csv(<<<'CSV'
            negeri,ppd
            JOHOR,johor bahru
            CSV);
        $result = (new DistrictImporter)->import($again, commit: true);

        $this->assertSame(1, $result->unchanged);
        $this->assertSame(['JOHOR BAHRU', 'KOTA TINGGI'], District::orderBy('name')->pluck('name')->all());
        $this->assertSame('J01', District::where('name', 'JOHOR BAHRU')->value('code'));
    }

    public function test_sport_import_matches_names_case_insensitively(): void
    {
        $file = $this->csv(<<<'CSV'
            nama_sukan,kod_sukan
            Bola Sepak,BS
            Olahraga,OL
            CSV);
        (new SportImporter)->import($file, commit: true);

        $again = $this->csv(<<<'CSV'
            nama_sukan
            BOLA SEPAK
            bola sepak
            CSV);
        $result = (new SportImporter)->import($again, commit: true);

        $this->assertSame(1, count($result->errors));
        $this->assertStringContainsString('Duplicate sport', $result->errors[0]['message']);
        $this->assertSame(2, Sport::count());
    }

    public function test_pld_import_requires_existing_school_and_sport_and_is_idempotent(): void
    {
        $school = School::factory()->create(['code' => 'JBA0001']);
        $sport = Sport::factory()->create(['name' => 'Bola Sepak', 'code' => 'BS']);

        $bad = $this->csv(<<<'CSV'
            kod_sekolah,sukan
            JBA9999,Bola Sepak
            JBA0001,Kriket
            CSV);
        $result = (new PldImporter)->import($bad, commit: true);
        $this->assertStringContainsString('Unknown kod_sekolah JBA9999', $result->errors[0]['message']);
        $this->assertStringContainsString('Unknown sukan', $result->errors[1]['message']);

        $good = $this->csv(<<<'CSV'
            kod_sekolah,sukan,kod_pld,aktif
            jba0001,bs,PLD-JHR-001,YA
            CSV);
        $this->assertSame(1, (new PldImporter)->import($good, commit: true)->created);
        $this->assertSame(1, (new PldImporter)->import($good, commit: true)->unchanged);

        $pld = Pld::firstOrFail();
        $this->assertSame([$school->id, $sport->id, 'PLD-JHR-001', true], [$pld->school_id, $pld->sport_id, $pld->code, $pld->is_active]);
    }

    public function test_import_command_dry_run_and_commit(): void
    {
        $file = $this->csv(<<<'CSV'
            nama_sukan
            Hoki
            CSV);

        $this->artisan('directory:import', ['type' => 'sports', 'file' => $file])
            ->expectsOutputToContain('Dry run only')
            ->assertSuccessful();
        $this->assertSame(0, Sport::count());

        $this->artisan('directory:import', ['type' => 'sports', 'file' => $file, '--commit' => true])
            ->expectsOutputToContain('Saved.')
            ->assertSuccessful();
        $this->assertSame(1, Sport::count());

        $this->artisan('directory:import', ['type' => 'teachers', 'file' => $file])
            ->assertExitCode(2);
    }

    public function test_import_command_fails_on_row_errors(): void
    {
        $file = $this->csv(<<<'CSV'
            kod_sekolah,sukan
            XXX0000,Hoki
            CSV);

        $this->artisan('directory:import', ['type' => 'plds', 'file' => $file, '--commit' => true])
            ->expectsOutputToContain('Nothing was saved')
            ->assertFailed();
    }

    private function csv(string $contents): string
    {
        $path = $this->tempPath('csv');
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * @param  list<list<int|string>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $path = $this->tempPath('xlsx');
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    private function tempPath(string $extension): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'spts-import-'.uniqid('', true).'.'.$extension;
        $this->tempFiles[] = $path;

        return $path;
    }
}

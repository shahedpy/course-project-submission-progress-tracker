<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BubtAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BubtAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $sourcePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sourcePath = storage_path('framework/testing/bubt-source-'.Str::uuid());
        File::ensureDirectoryExists($this->sourcePath.'/json_data/bubt_api');
        File::ensureDirectoryExists($this->sourcePath.'/json_data/faculties');
        File::ensureDirectoryExists($this->sourcePath.'/faculties/cse');
        config([
            'cpspt.bubt_data_path' => $this->sourcePath,
            'cpspt.bubt_student_csv_path' => null,
            'cpspt.bubt_student_department' => null,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sourcePath);
        parent::tearDown();
    }

    public function test_it_imports_accounts_assigns_sections_and_writes_private_one_time_credentials(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $students = [];
        for ($roll = 1; $roll <= 46; $roll++) {
            $studentId = '2024000'.str_pad((string) $roll, 4, '0', STR_PAD_LEFT);
            $students[] = [
                'sis_std_id' => $studentId,
                'sis_std_name' => 'Example Student '.$roll,
                'sis_std_prgrm_sn' => 'CSE',
                'sis_std_intk' => '45',
                'sis_std_email' => "student{$roll}@example.test",
                'sis_std_father' => 'Must not be imported',
                'sis_std_blood' => 'Must not be imported',
                'gazo' => 'data:image/jpeg;base64,',
            ];
        }

        File::put(
            $this->sourcePath.'/json_data/bubt_api/student_verify.json',
            json_encode($students, JSON_THROW_ON_ERROR),
        );
        File::put(
            $this->sourcePath.'/json_data/faculties/all_faculties.json',
            json_encode([
                'data' => [
                    [
                        'teacher_code' => 'F001',
                        'teacher_name' => 'Example Faculty',
                        'email' => 'faculty@example.test',
                        'designation' => 'Lecturer',
                        'program' => 'CSE',
                        'image' => 'https://example.test/Example%20Faculty_1.png',
                        'phone' => 'Must not be imported',
                    ],
                    [
                        'teacher_code' => 'F002',
                        'teacher_name' => 'Another Faculty',
                        'email' => 'faculty@example.test',
                        'designation' => 'Assistant Professor',
                        'program' => 'CSE',
                        'image' => '',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        );
        File::put($this->sourcePath.'/faculties/cse/Example Faculty_1.png', 'authorized-image');

        app(BubtAccountSeeder::class)->run();

        $this->assertSame(46, User::query()->where('role', User::STUDENT)->count());
        $this->assertSame(2, User::query()->where('role', User::SUPERVISOR)->count());
        $this->assertSame(45, User::query()->where('role', User::STUDENT)->where('section', '1')->count());
        $this->assertSame(1, User::query()->where('role', User::STUDENT)->where('section', '2')->count());
        $this->assertSame('1', User::query()->where('student_id', '20240000001')->value('section'));

        $faculty = User::query()->where('username', 'f001')->firstOrFail();
        $this->assertTrue($faculty->must_change_password);
        $this->assertSame('Lecturer', $faculty->designation);
        Storage::disk('public')->assertExists($faculty->avatar_path);

        $duplicateEmailAccount = User::query()->where('username', 'f002')->firstOrFail();
        $this->assertStringEndsWith('@faculty.bubt.invalid', $duplicateEmailAccount->email);

        $credentialReports = Storage::disk('local')->files('bubt-import-credentials');
        $this->assertCount(1, $credentialReports);
        $reportPath = Storage::disk('local')->path($credentialReports[0]);
        $this->assertSame(0600, fileperms($reportPath) & 0777);
        $credentialRows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', '\\'), array_slice(
            explode("\n", trim(Storage::disk('local')->get($credentialReports[0]))),
            1,
        ));
        $this->assertCount(48, $credentialRows);
        $this->assertCount(48, array_unique(array_column($credentialRows, 2)));
        $passwordHash = $faculty->password;

        app(BubtAccountSeeder::class)->run();

        $this->assertSame(48, User::query()->count());
        $this->assertSame($passwordHash, $faculty->fresh()->password);
        $this->assertCount(1, Storage::disk('local')->files('bubt-import-credentials'));
    }

    public function test_it_imports_csv_roster_only_preserving_sections_and_ignoring_non_profile_fields(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $csvDirectory = $this->sourcePath.'/student-roster';
        File::ensureDirectoryExists($csvDirectory);
        $headers = [
            'student_id',
            'name',
            'intake',
            'section',
            'cgpa',
            'credits_completed',
            'email',
            'phone',
            'group_id',
            'group_name',
            'is_leader',
        ];
        $this->writeCsv($csvDirectory.'/students_1.csv', $headers, [
            ['S1001', 'CSV Student One', '45', '02', '3.50', '90', 'one@example.test', '5551111', 'G1', 'Group One', 'true'],
            ['S1001', 'CSV Student One', '45', '02', '3.50', '90', 'one@example.test', '5551111', 'G1', 'Group One', 'true'],
            ['S1002', 'CSV Student Two', '45', '03', '3.25', '87', 'one@example.test', '5552222', 'G2', 'Group Two', 'false'],
        ]);
        $this->writeCsv($csvDirectory.'/students.csv', $headers, []);
        config([
            'cpspt.bubt_data_path' => null,
            'cpspt.bubt_student_csv_path' => $csvDirectory,
            'cpspt.bubt_student_department' => 'Computer Science Engineering',
        ]);

        app(BubtAccountSeeder::class)->run();

        $students = User::query()->where('role', User::STUDENT)->orderBy('student_id')->get();
        $this->assertCount(2, $students);
        $this->assertSame('Computer Science Engineering', $students[0]->department);
        $this->assertSame('02', $students[0]->section);
        $this->assertSame('03', $students[1]->section);
        $this->assertTrue($students[0]->must_change_password);
        $this->assertStringEndsWith('@students.bubt.invalid', $students[1]->email);
        $this->assertNotContains('phone', array_keys($students[0]->getAttributes()));
        $this->assertNotContains('cgpa', array_keys($students[0]->getAttributes()));
        $this->assertNotContains('group_id', array_keys($students[0]->getAttributes()));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function writeCsv(string $path, array $headers, array $rows): void
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '\\');
        }
        rewind($handle);
        File::put($path, stream_get_contents($handle));
        fclose($handle);
    }
}

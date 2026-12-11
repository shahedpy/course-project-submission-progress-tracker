<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

class BubtAccountSeeder extends Seeder
{
    private const STUDENTS_PER_SECTION = 45;

    public function run(): void
    {
        $root = config('cpspt.bubt_data_path');
        $csvDirectory = config('cpspt.bubt_student_csv_path');
        $hasDataPath = is_string($root) && trim($root) !== '';
        $hasCsvDirectory = is_string($csvDirectory) && trim($csvDirectory) !== '';
        if (! $hasDataPath && ! $hasCsvDirectory) {
            throw new LogicException('Set CPSPT_BUBT_DATA_PATH or CPSPT_BUBT_STUDENT_CSV_PATH before importing BUBT accounts.');
        }

        $students = [];
        $facultyAccounts = [];
        $photoIndex = [];
        if ($hasDataPath) {
            $students = $this->readRecords($root.'/json_data/bubt_api/student_verify.json');
            $facultyPayload = $this->readJson($root.'/json_data/faculties/all_faculties.json');
            if (! is_array($facultyPayload['data'] ?? null)) {
                throw new RuntimeException('The BUBT faculty JSON must contain a data list.');
            }

            $photoIndex = $this->indexFacultyPhotos($root.'/faculties');
        }
        $counts = [
            'duplicate_faculty_codes' => 0,
            'duplicate_student_ids' => 0,
            'invalid_source_records' => 0,
            'invalid_student_records' => 0,
            'existing_accounts' => 0,
            'generated_emails' => 0,
        ];
        if ($hasDataPath) {
            $facultyAccounts = $this->uniqueFacultyAccounts($facultyPayload['data'], $photoIndex, $counts);
        }
        $students = [...$students, ...$this->readStudentCsvRecords()];
        $studentAccounts = $this->studentAccounts($students, $counts);
        $this->assignStudentSections($studentAccounts);
        $accounts = $this->prepareNewAccounts(
            [...$facultyAccounts, ...$studentAccounts],
            $counts,
        );

        if ($accounts === []) {
            $this->command?->info('No new BUBT accounts to import.');

            return;
        }

        [$credentialsDisk, $credentialsPath] = $this->writeCredentials($accounts);
        $writtenPhotos = [];
        $photoCount = 0;

        try {
            DB::transaction(function () use ($accounts, &$writtenPhotos, &$photoCount): void {
                foreach ($accounts as $account) {
                    $avatarPath = $this->storeAvatar($account, $writtenPhotos, $photoCount);
                    $user = User::create([
                        'name' => $account['name'],
                        'username' => $account['username'],
                        'email' => $account['email'],
                        'password' => $account['temporary_password'],
                        'student_id' => $account['student_id'],
                        'department' => $account['department'],
                        'section' => $account['section'],
                        'intake' => $account['intake'],
                        'designation' => $account['designation'],
                        'avatar_path' => $avatarPath,
                    ]);
                    $user->role = $account['role'];
                    $user->must_change_password = true;
                    $user->save();
                }
            });
        } catch (Throwable $exception) {
            foreach ($writtenPhotos as $path) {
                Storage::disk('public')->delete($path);
            }
            if (! $credentialsDisk->delete($credentialsPath)) {
                Log::warning('Could not remove a BUBT credential report after a failed import.', [
                    'path' => $credentialsPath,
                ]);
            }

            throw $exception;
        }

        $facultyCount = count(array_filter($accounts, fn (array $account): bool => $account['role'] === User::SUPERVISOR));
        $studentCount = count(array_filter($accounts, fn (array $account): bool => $account['role'] === User::STUDENT));
        $this->command?->info(sprintf(
            'Imported %d BUBT accounts (%d faculty, %d student%s); saved %d photos. Private temporary credentials: %s',
            count($accounts),
            $facultyCount,
            $studentCount,
            $studentCount === 1 ? '' : 's',
            $photoCount,
            $credentialsDisk->path($credentialsPath),
        ));
        if ($counts['duplicate_faculty_codes'] > 0 || $counts['duplicate_student_ids'] > 0 || $counts['invalid_source_records'] > 0 || $counts['invalid_student_records'] > 0 || $counts['existing_accounts'] > 0 || $counts['generated_emails'] > 0) {
            $this->command?->warn(sprintf(
                'Skipped duplicate faculty rows: %d; duplicate student IDs: %d; invalid faculty rows: %d; invalid student rows: %d; existing accounts: %d; generated placeholder emails: %d.',
                $counts['duplicate_faculty_codes'],
                $counts['duplicate_student_ids'],
                $counts['invalid_source_records'],
                $counts['invalid_student_records'],
                $counts['existing_accounts'],
                $counts['generated_emails'],
            ));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function uniqueFacultyAccounts(array $records, array $photoIndex, array &$counts): array
    {
        $accounts = [];
        $seenCodes = [];

        foreach ($records as $record) {
            if (! is_array($record)) {
                $counts['invalid_source_records']++;

                continue;
            }

            $code = trim((string) ($record['teacher_code'] ?? ''));
            $name = trim((string) ($record['teacher_name'] ?? ''));
            if ($code === '' || $name === '') {
                $counts['invalid_source_records']++;

                continue;
            }

            $normalizedCode = mb_strtolower($code);
            if (isset($seenCodes[$normalizedCode])) {
                $counts['duplicate_faculty_codes']++;

                continue;
            }
            $seenCodes[$normalizedCode] = true;

            $program = trim((string) ($record['program'] ?? ''));
            $username = $this->facultyUsername($code, $name, $program);
            $accounts[] = [
                'name' => $this->limit($name, 255),
                'username' => $username,
                'email' => trim((string) ($record['email'] ?? '')),
                'role' => User::SUPERVISOR,
                'student_id' => null,
                'department' => $this->limit($program, 100),
                'section' => null,
                'intake' => null,
                'designation' => $this->limit(trim((string) ($record['designation'] ?? '')), 100),
                'photo_source' => $this->findFacultyPhoto($record, $photoIndex),
                'photo_data' => null,
            ];
        }

        return $accounts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function studentAccounts(array $records, array &$counts): array
    {
        $accounts = [];
        $seenIds = [];

        foreach ($records as $record) {
            if (! is_array($record)) {
                $counts['invalid_student_records']++;

                continue;
            }

            $studentId = trim((string) ($record['sis_std_id'] ?? ''));
            $name = trim((string) ($record['sis_std_name'] ?? ''));
            if ($studentId === '' || $name === '') {
                $counts['invalid_student_records']++;

                continue;
            }

            if (isset($seenIds[$studentId])) {
                $counts['duplicate_student_ids']++;

                continue;
            }
            $seenIds[$studentId] = true;

            $program = trim((string) ($record['sis_std_prgrm_sn'] ?? ''));
            $section = trim((string) ($record['section'] ?? ''));
            $accounts[] = [
                'name' => $this->limit($name, 255),
                'username' => $studentId,
                'email' => trim((string) ($record['sis_std_email'] ?? '')),
                'role' => User::STUDENT,
                'student_id' => $this->limit($studentId, 20),
                'department' => $this->limit($program, 100),
                'section' => $section === '' ? null : $this->limit($section, 50),
                'intake' => $this->limit(trim((string) ($record['sis_std_intk'] ?? '')), 20),
                'designation' => null,
                'photo_source' => null,
                'photo_data' => $this->decodeStudentPhoto($record['gazo'] ?? null),
            ];
        }

        return $accounts;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readStudentCsvRecords(): array
    {
        $directory = config('cpspt.bubt_student_csv_path');
        if (! is_string($directory) || trim($directory) === '') {
            return [];
        }

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if (! is_dir($directory) || ! is_readable($directory)) {
            throw new RuntimeException('The BUBT student CSV directory is missing or unreadable: '.$directory);
        }

        $department = config('cpspt.bubt_student_department');
        if (! is_string($department) || trim($department) === '') {
            throw new LogicException('CPSPT_BUBT_STUDENT_DEPARTMENT is required when importing student CSV files.');
        }

        $requiredHeaders = ['student_id', 'name', 'intake', 'section', 'email'];
        $records = [];
        foreach (['students_1.csv', 'students.csv'] as $filename) {
            $path = $directory.DIRECTORY_SEPARATOR.$filename;
            if (! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('A required BUBT student CSV file is missing or unreadable: '.$path);
            }

            $handle = fopen($path, 'r');
            if ($handle === false) {
                throw new RuntimeException('A BUBT student CSV file could not be opened: '.$path);
            }

            try {
                $headers = fgetcsv($handle, null, ',', '"', '\\');
                if ($headers === false) {
                    throw new RuntimeException('A BUBT student CSV file has no header row: '.$path);
                }

                $headers = array_map(
                    fn (mixed $header): string => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header) ?? '')),
                    $headers,
                );
                if (count($headers) !== count(array_unique($headers)) || array_diff($requiredHeaders, $headers) !== []) {
                    throw new RuntimeException('A BUBT student CSV file has missing or duplicate required headers: '.$path);
                }

                $line = 1;
                while (($values = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
                    $line++;
                    if (count($values) === 1 && ($values[0] === null || trim($values[0]) === '')) {
                        continue;
                    }
                    if (count($values) !== count($headers)) {
                        throw new RuntimeException(sprintf('A BUBT student CSV row has an invalid column count at %s:%d.', $path, $line));
                    }

                    $row = array_combine($headers, $values);
                    $records[] = [
                        'sis_std_id' => trim((string) $row['student_id']),
                        'sis_std_name' => trim((string) $row['name']),
                        'sis_std_prgrm_sn' => trim($department),
                        'sis_std_intk' => trim((string) $row['intake']),
                        'sis_std_email' => trim((string) $row['email']),
                        'section' => trim((string) $row['section']),
                    ];
                }
            } finally {
                fclose($handle);
            }
        }

        return $records;
    }

    /**
     * @param  list<array<string, mixed>>  $accounts
     */
    private function assignStudentSections(array &$accounts): void
    {
        $groups = [];
        foreach ($accounts as $index => $account) {
            if ($account['role'] !== User::STUDENT || $account['section'] !== null) {
                continue;
            }

            $key = mb_strtolower($account['department'].'|'.$account['intake']);
            $groups[$key][] = $index;
        }

        foreach ($groups as $indexes) {
            usort($indexes, fn (int $left, int $right): int => strnatcmp(
                $accounts[$left]['student_id'],
                $accounts[$right]['student_id'],
            ));
            foreach ($indexes as $position => $index) {
                $accounts[$index]['section'] = (string) (intdiv($position, self::STUDENTS_PER_SECTION) + 1);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $accounts
     * @return list<array<string, mixed>>
     */
    private function prepareNewAccounts(array $accounts, array &$counts): array
    {
        $existingEmails = User::query()
            ->pluck('email')
            ->map(fn (string $email): string => mb_strtolower($email))
            ->all();
        $reservedEmails = array_fill_keys($existingEmails, true);
        $reservedUsernames = [];
        $newAccounts = [];

        foreach ($accounts as $account) {
            $username = $account['username'];
            if (isset($reservedUsernames[mb_strtolower($username)]) || $this->accountExists($account)) {
                $counts['existing_accounts']++;

                continue;
            }
            $reservedUsernames[mb_strtolower($username)] = true;

            $email = mb_strtolower(trim($account['email']));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($reservedEmails[$email]) || strlen($email) > 255) {
                $email = $this->placeholderEmail($account['role'], $username, $reservedEmails);
                $counts['generated_emails']++;
            }
            $reservedEmails[$email] = true;

            $account['email'] = $email;
            $account['temporary_password'] = bin2hex(random_bytes(24));
            $newAccounts[] = $account;
        }

        return $newAccounts;
    }

    private function accountExists(array $account): bool
    {
        return User::query()
            ->where(function ($query) use ($account): void {
                $query->where('username', $account['username']);
                if ($account['student_id'] !== null) {
                    $query->orWhere('student_id', $account['student_id']);
                }
            })
            ->exists();
    }

    private function placeholderEmail(string $role, string $username, array $reservedEmails): string
    {
        $localPart = Str::slug($username, '-');
        $domain = $role === User::STUDENT ? 'students.bubt.invalid' : 'faculty.bubt.invalid';
        $candidate = $localPart.'@'.$domain;
        $suffix = 1;

        while (isset($reservedEmails[$candidate]) || User::query()->where('email', $candidate)->exists()) {
            $candidate = $localPart.'-'.$suffix.'@'.$domain;
            $suffix++;
        }

        return $candidate;
    }

    private function facultyUsername(string $code, string $name, string $program): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/', $code) === 1) {
            return mb_strtolower($code);
        }

        return 'faculty-'.substr(hash('sha256', $code.'|'.$name.'|'.$program), 0, 16);
    }

    private function limit(string $value, int $length): string
    {
        return mb_substr($value, 0, $length);
    }

    private function readRecords(string $path): array
    {
        $data = $this->readJson($path);
        if (! is_array($data)) {
            throw new RuntimeException('A BUBT JSON file must contain an object or list of objects.');
        }

        return array_is_list($data) ? $data : [$data];
    }

    private function readJson(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('A required BUBT data file is missing or unreadable: '.$path);
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new RuntimeException('A required BUBT JSON file does not contain an object or list.');
        }

        return $data;
    }

    private function indexFacultyPhotos(string $directory): array
    {
        if (! is_dir($directory) || ! is_readable($directory)) {
            throw new RuntimeException('The BUBT faculty photos directory is missing or unreadable: '.$directory);
        }

        $byFilename = [];
        $byName = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile()) {
                continue;
            }

            $extension = mb_strtolower($file->getExtension());
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $path = $file->getPathname();
            $byFilename[mb_strtolower($file->getFilename())][] = $path;
            $stem = preg_replace('/_\d+$/', '', $file->getBasename('.'.$file->getExtension())) ?? '';
            $byName[$this->normalizeName($stem)][] = $path;
        }

        $this->sortPhotoPaths($byFilename);
        $this->sortPhotoPaths($byName);

        return ['filename' => $byFilename, 'name' => $byName];
    }

    private function sortPhotoPaths(array &$index): void
    {
        foreach ($index as &$paths) {
            sort($paths, SORT_STRING);
        }
        unset($paths);
    }

    private function findFacultyPhoto(array $record, array $photoIndex): ?string
    {
        $imagePath = (string) parse_url((string) ($record['image'] ?? ''), PHP_URL_PATH);
        $filename = mb_strtolower(basename(rawurldecode($imagePath)));
        if ($filename !== '' && isset($photoIndex['filename'][$filename][0])) {
            return $photoIndex['filename'][$filename][0];
        }

        $name = $this->normalizeName((string) ($record['teacher_name'] ?? ''));

        return $photoIndex['name'][$name][0] ?? null;
    }

    private function normalizeName(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value)) ?? '';
    }

    private function decodeStudentPhoto(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.*)$/s', $value, $matches) !== 1) {
            return null;
        }

        $contents = base64_decode($matches[2], true);
        if ($contents === false || $contents === '' || strlen($contents) > 5 * 1024 * 1024) {
            return null;
        }

        return [
            'contents' => $contents,
            'extension' => $matches[1] === 'jpeg' ? 'jpg' : $matches[1],
        ];
    }

    private function storeAvatar(array $account, array &$writtenPhotos, int &$photoCount): ?string
    {
        $source = $account['photo_source'];
        $photoData = $account['photo_data'];
        if ($source === null && $photoData === null) {
            return null;
        }

        if ($photoData !== null) {
            $contents = $photoData['contents'];
            $extension = $photoData['extension'];
        } else {
            $contents = file_get_contents($source);
            if ($contents === false) {
                throw new RuntimeException('A matched BUBT faculty photo could not be read.');
            }
            $extension = mb_strtolower(pathinfo($source, PATHINFO_EXTENSION));
        }

        $path = 'bubt/profiles/'.hash('sha256', $account['username']).'.'.$extension;
        if (! Storage::disk('public')->put($path, $contents)) {
            throw new RuntimeException('A BUBT profile photo could not be stored.');
        }
        $writtenPhotos[] = $path;
        $photoCount++;

        return $path;
    }

    /**
     * @return array{0: Filesystem, 1: string}
     */
    private function writeCredentials(array $accounts): array
    {
        $disk = Storage::disk('local');
        $directory = 'bubt-import-credentials';
        $disk->makeDirectory($directory);
        $absoluteDirectory = $disk->path($directory);
        if (! chmod($absoluteDirectory, 0700)) {
            throw new RuntimeException('The private BUBT credentials directory permissions could not be secured.');
        }

        $relativePath = $directory.'/credentials-'.now()->format('Ymd-His').'-'.Str::random(8).'.csv';
        $absolutePath = $disk->path($relativePath);
        $handle = fopen($absolutePath, 'x');
        if ($handle === false) {
            throw new RuntimeException('A private BUBT credentials report could not be created.');
        }

        try {
            if (fputcsv($handle, ['username', 'role', 'temporary_password'], ',', '"', '\\') === false) {
                throw new RuntimeException('The BUBT credentials report header could not be written.');
            }
            foreach ($accounts as $account) {
                if (fputcsv($handle, [$account['username'], $account['role'], $account['temporary_password']], ',', '"', '\\') === false) {
                    throw new RuntimeException('A BUBT credential could not be written to the private report.');
                }
            }
        } catch (Throwable $exception) {
            fclose($handle);
            unlink($absolutePath);

            throw $exception;
        }
        fclose($handle);

        if (! chmod($absolutePath, 0600)) {
            unlink($absolutePath);

            throw new RuntimeException('The private BUBT credentials report permissions could not be secured.');
        }

        return [$disk, $relativePath];
    }
}

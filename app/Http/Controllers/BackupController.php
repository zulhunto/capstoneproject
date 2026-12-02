<?php

namespace App\Http\Controllers;

use App\Models\MasterBidangStudi;
use App\Models\MasterEkstrakurikuler;
use App\Models\MasterKonsentrasiKeahlian;
use App\Models\MasterMataPelajaran;
use App\Models\MasterProgramKeahlian;
use App\Models\MasterTahunPelajaran;
use App\Models\NilaiAkademik;
use App\Models\NilaiEkstrakurikuler;
use App\Models\RekapSemesterSiswa;
use App\Models\Siswa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class BackupController extends Controller
{
    /**
     * Daftar tabel aplikasi yang dicadangkan & dipulihkan (urutan parent -> child).
     * Tabel `users` tidak disertakan dalam penghapusan agar akun yang sedang login tetap aman.
     */
    private const BACKUP_TABLES = [
        'master_bidang_studi' => 'Master Bidang Studi',
        'master_program_keahlian' => 'Master Program Keahlian',
        'master_konsentrasi_keahlian' => 'Master Konsentrasi Keahlian (Jurusan)',
        'master_tahun_pelajaran' => 'Master Tahun Pelajaran',
        'master_mata_pelajaran' => 'Master Mata Pelajaran',
        'master_ekstrakurikuler' => 'Master Ekstrakurikuler',
        'siswa' => 'Data Identitas & Buku Induk Siswa',
        'nilai_akademik' => 'Nilai Akademik Semester Siswa',
        'nilai_ekstrakurikuler' => 'Nilai Ekstrakurikuler Siswa',
        'rekap_semester_siswa' => 'Rekap Kehadiran, PKL & Kenaikan Semester',
    ];

    public function index(): Response
    {
        $tablesSummary = [];
        $totalDbRecords = 0;

        foreach (self::BACKUP_TABLES as $tableName => $label) {
            $count = Schema::hasTable($tableName) ? DB::table($tableName)->count() : 0;
            $totalDbRecords += $count;
            $tablesSummary[] = [
                'table' => $tableName,
                'label' => $label,
                'count' => $count,
                'category' => str_starts_with($tableName, 'master_') ? 'Data Master' : 'Data Siswa & Nilai',
            ];
        }

        // Hitung jumlah & ukuran file pasfoto di storage/app/public/pasfoto
        $photoFiles = Storage::disk('public')->exists('pasfoto')
            ? Storage::disk('public')->files('pasfoto')
            : [];

        $validPhotoCount = 0;
        $totalPhotoBytes = 0;

        foreach ($photoFiles as $filePath) {
            $basename = basename($filePath);
            if (str_starts_with($basename, '.')) {
                continue;
            }
            $validPhotoCount++;
            try {
                $totalPhotoBytes += Storage::disk('public')->size($filePath);
            } catch (\Throwable) {
                // Abaikan jika gagal membaca ukuran file tunggal
            }
        }

        $totalMasterRecords = MasterBidangStudi::count()
            + MasterProgramKeahlian::count()
            + MasterKonsentrasiKeahlian::count()
            + MasterTahunPelajaran::count()
            + MasterMataPelajaran::count()
            + MasterEkstrakurikuler::count();

        return Inertia::render('Backup/Index', [
            'stats' => [
                'total_siswa' => Siswa::count(),
                'total_nilai_akademik' => NilaiAkademik::count(),
                'total_nilai_ekskul' => NilaiEkstrakurikuler::count(),
                'total_rekap_semester' => RekapSemesterSiswa::count(),
                'total_master_records' => $totalMasterRecords,
                'total_db_records' => $totalDbRecords,
                'total_pasfoto' => $validPhotoCount,
                'total_pasfoto_size_bytes' => $totalPhotoBytes,
                'tables_summary' => $tablesSummary,
            ],
        ]);
    }

    /**
     * Mengunduh arsip .ZIP yang berisi:
     * 1. File SQL Database (`database_bukuinduk_YYYY-MM-DD_HHmmss.sql`)
     * 2. Folder `pasfoto/` berisi seluruh foto pasfoto siswa yang tersimpan
     */
    public function downloadBackup(): BinaryFileResponse|RedirectResponse
    {
        $timestamp = now()->format('Y-m-d_His');
        $sqlFilename = "database_bukuinduk_{$timestamp}.sql";
        $zipFilename = "Backup_SI_KARANJI_{$timestamp}.zip";

        $sqlContent = $this->generateSqlDump($timestamp);

        $tempZipPath = tempnam(sys_get_temp_dir(), 'backup_sikaranji_') . '.zip';
        $zip = new ZipArchive();

        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return redirect()->back()->with('error', 'Gagal membuat berkas arsip ZIP cadangan di server.');
        }

        // 1. Masukkan file database .sql ke dalam ZIP
        $zip->addFromString($sqlFilename, $sqlContent);

        // 2. Masukkan seluruh file pasfoto siswa ke dalam folder pasfoto/ di dalam ZIP
        $photoCount = 0;
        if (Storage::disk('public')->exists('pasfoto')) {
            $photoFiles = Storage::disk('public')->files('pasfoto');
            foreach ($photoFiles as $relPath) {
                $basename = basename($relPath);
                if (str_starts_with($basename, '.')) {
                    continue;
                }
                $fullPath = Storage::disk('public')->path($relPath);
                if (is_file($fullPath) && is_readable($fullPath)) {
                    $zip->addFile($fullPath, 'pasfoto/' . $basename);
                    $photoCount++;
                }
            }
        }

        if ($photoCount === 0) {
            $zip->addEmptyDir('pasfoto');
        }

        // 3. Tambahkan file panduan singkat di dalam ZIP
        $readme = "=================================================================\n"
            . "ARSIP CADANGAN (BACKUP) - SI KARANJI (BUKU INDUK SISWA SMK)\n"
            . "=================================================================\n"
            . "Waktu Pembuatan Backup : " . now()->format('d F Y H:i:s') . "\n"
            . "Berkas Database SQL    : {$sqlFilename}\n"
            . "Jumlah Pasfoto Siswa   : {$photoCount} berkas foto (di dalam folder pasfoto/)\n\n"
            . "PETUNJUK PEMULIHAN (IMPORT DATABASE):\n"
            . "1. Ekstrak berkas ZIP ini di komputer Anda.\n"
            . "2. Buka menu 'Backup & Import Data' pada aplikasi SI KARANJI.\n"
            . "3. Pilih berkas '{$sqlFilename}' pada bagian Import Database (.SQL).\n"
            . "4. Pilih mode import:\n"
            . "   - Hapus & Gantikan Data Sebelumnya (untuk mengganti seluruh data dengan isi backup ini)\n"
            . "   - Tambahkan / Gabungkan Data (untuk menambahkan data tanpa menghapus data yang sudah ada)\n"
            . "=================================================================\n";
        $zip->addFromString('PANDUAN_BACKUP.txt', $readme);

        $zip->close();

        return response()->download($tempZipPath, $zipFilename, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Memulihkan / mengimpor data dari file database (.sql) dengan pilihan:
     * - `replace`: Hapus seluruh data Siswa, Nilai, Absensi & Data Master sebelumnya (akun `users` tetap dipertahankan), lalu masukkan data baru.
     * - `append` : Tambahkan / gabungkan data dari file `.sql` tanpa menghapus data yang sudah ada.
     */
    public function importDatabase(Request $request): RedirectResponse
    {
        $request->validate([
            'sql_file' => [
                'required',
                'file',
                'max:51200', // Maksimal 50MB
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value instanceof UploadedFile) {
                        $ext = strtolower($value->getClientOriginalExtension());
                        if ($ext !== 'sql') {
                            $fail("Tipe berkas keliru (.{$ext}). Fitur Import Database hanya menerima berkas database berekstensi .SQL (silakan ekstrak berkas .ZIP backup terlebih dahulu).");
                        }
                    }
                },
            ],
            'import_mode' => ['required', 'in:replace,append'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('sql_file');
        $mode = (string) $request->input('import_mode');

        $rawContent = file_get_contents($file->getRealPath());
        if ($rawContent === false || trim($rawContent) === '') {
            return redirect()->back()->with('error', 'Berkas .SQL yang diunggah kosong atau tidak dapat dibaca.');
        }

        // Parse seluruh perintah INSERT INTO dari berkas .SQL
        $parsedByTable = $this->parseSqlInsertStatements($rawContent);

        $totalParsedRows = 0;
        foreach ($parsedByTable as $rows) {
            $totalParsedRows += count($rows);
        }

        if ($totalParsedRows === 0) {
            return redirect()->back()->with(
                'error',
                'Tidak ditemukan data tabel Buku Induk yang valid di dalam berkas .SQL tersebut. Pastikan Anda mengunggah berkas .SQL hasil Backup SI KARANJI.'
            );
        }

        $importedStats = [];

        try {
            Schema::disableForeignKeyConstraints();

            DB::transaction(function () use ($mode, $parsedByTable, &$importedStats) {
                if ($mode === 'replace') {
                    // Hapus data lama dari tabel child ke parent (tabel `users` TIDAK dihapus)
                    $reverseTables = array_reverse(array_keys(self::BACKUP_TABLES));
                    foreach ($reverseTables as $tableName) {
                        if (Schema::hasTable($tableName)) {
                            DB::table($tableName)->delete();
                        }
                    }

                    // Masukkan seluruh baris baru sesuai urutan parent -> child
                    foreach (array_keys(self::BACKUP_TABLES) as $tableName) {
                        $rows = $parsedByTable[$tableName] ?? [];
                        if (empty($rows) || ! Schema::hasTable($tableName)) {
                            continue;
                        }

                        $validCols = Schema::getColumnListing($tableName);
                        $validColSet = array_flip($validCols);

                        $cleanRows = [];
                        foreach ($rows as $r) {
                            $filtered = array_intersect_key($r, $validColSet);
                            if (! empty($filtered)) {
                                $cleanRows[] = $filtered;
                            }
                        }

                        foreach (array_chunk($cleanRows, 200) as $chunk) {
                            DB::table($tableName)->insert($chunk);
                        }

                        $importedStats[$tableName] = count($cleanRows);
                    }
                } else {
                    // Mode `append`: Tambahkan / gabungkan data tanpa menghapus data yang sudah ada,
                    // lengkap dengan pemetaan ulang foreign key (ID Remapping) agar tidak bentrok dengan ID yang sudah ada.
                    $this->executeAppendImport($parsedByTable, $importedStats);
                }
            });
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal mengimpor database .SQL: ' . $e->getMessage());
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $totalImported = array_sum($importedStats);
        $siswaImported = $importedStats['siswa'] ?? 0;
        $nilaiImported = ($importedStats['nilai_akademik'] ?? 0)
            + ($importedStats['nilai_ekstrakurikuler'] ?? 0)
            + ($importedStats['rekap_semester_siswa'] ?? 0);

        $modeLabel = $mode === 'replace'
            ? 'Data lama berhasil dihapus & digantikan dengan data backup baru'
            : 'Data backup berhasil ditambahkan & digabungkan ke database';

        return redirect()->back()->with(
            'success',
            "{$modeLabel} ({$totalImported} total baris data diproses: {$siswaImported} siswa, {$nilaiImported} catatan nilai & rekap)."
        );
    }

    /**
     * Menghasilkan isi file dump .SQL standar untuk seluruh tabel Buku Induk.
     */
    private function generateSqlDump(string $timestamp): string
    {
        $lines = [];
        $lines[] = '-- =========================================================================';
        $lines[] = '-- SI KARANJI - SISTEM INFORMASI BUKU INDUK SISWA SMK';
        $lines[] = '-- SQL DATABASE BACKUP DUMP';
        $lines[] = '-- Generated at: ' . now()->toDateTimeString();
        $lines[] = '-- Backup ID   : ' . $timestamp;
        $lines[] = '-- Catatan     : Tabel users tidak disertakan agar akun login tetap terjaga.';
        $lines[] = '-- =========================================================================';
        $lines[] = '';

        foreach (self::BACKUP_TABLES as $tableName => $label) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $rows = DB::table($tableName)->orderBy('id')->get();
            $count = $rows->count();

            $lines[] = "-- -------------------------------------------------------------------------";
            $lines[] = "-- Tabel: `{$tableName}` ({$label}) — {$count} baris";
            $lines[] = "-- -------------------------------------------------------------------------";

            if ($count === 0) {
                $lines[] = '';
                continue;
            }

            foreach ($rows as $rowObj) {
                $rowArr = (array) $rowObj;
                $columns = array_map(fn ($col) => "`{$col}`", array_keys($rowArr));
                $values = array_map(fn ($val) => $this->escapeSqlValue($val), array_values($rowArr));

                $lines[] = sprintf(
                    'INSERT INTO `%s` (%s) VALUES (%s);',
                    $tableName,
                    implode(', ', $columns),
                    implode(', ', $values)
                );
            }

            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function escapeSqlValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $str = (string) $value;
        $escaped = str_replace(
            ['\\', "'", "\r", "\n", "\0"],
            ['\\\\', "''", '\\r', '\\n', '\\0'],
            $str
        );

        return "'{$escaped}'";
    }

    /**
     * Mem-parsing perintah INSERT INTO `table` (`col1`, `col2`) VALUES (...), (...);
     * dari file .SQL secara aman dan lintas-database (MySQL / MariaDB / SQLite).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function parseSqlInsertStatements(string $sqlContent): array
    {
        $allowedTables = array_keys(self::BACKUP_TABLES);
        $allowedSet = array_flip($allowedTables);
        $result = [];

        foreach ($allowedTables as $t) {
            $result[$t] = [];
        }

        // Hapus baris komentar SQL (-- ... dan /* ... */)
        $cleanLines = [];
        foreach (preg_split('/\r\n|\r|\n/', $sqlContent) as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                continue;
            }
            $cleanLines[] = $line;
        }
        $cleanSql = implode("\n", $cleanLines);

        // Tangkap setiap statement INSERT INTO [IGNORE] `table` (`cols`) VALUES ...;
        $pattern = '/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+[`"\']?([a-zA-Z0-9_]+)[`"\']?\s*\(([^)]+)\)\s*VALUES\s*(.+?);\s*$/im';

        if (! preg_match_all($pattern, $cleanSql, $matches, PREG_SET_ORDER)) {
            return $result;
        }

        foreach ($matches as $match) {
            $tableName = strtolower(trim($match[1]));
            if (! isset($allowedSet[$tableName])) {
                continue;
            }

            $rawCols = explode(',', $match[2]);
            $columns = array_map(
                fn ($c) => trim($c, " \t\n\r\0\x0B`\"'"),
                $rawCols
            );

            $valuesSection = trim($match[3]);
            $tuples = $this->extractValueTuples($valuesSection);

            foreach ($tuples as $tupleStr) {
                $parsedValues = $this->parseTupleValues($tupleStr);
                if (count($parsedValues) !== count($columns)) {
                    continue;
                }
                $rowAssoc = array_combine($columns, $parsedValues);
                if ($rowAssoc !== false) {
                    $result[$tableName][] = $rowAssoc;
                }
            }
        }

        return $result;
    }

    /**
     * Memisahkan satu atau banyak tuple `(...), (...)` dalam klausa VALUES.
     *
     * @return array<int, string>
     */
    private function extractValueTuples(string $valuesSection): array
    {
        $tuples = [];
        $len = strlen($valuesSection);
        $inString = false;
        $stringChar = '';
        $depth = 0;
        $current = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = $valuesSection[$i];

            if ($inString) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $current .= $ch . $valuesSection[$i + 1];
                    $i++;
                    continue;
                }
                if ($ch === $stringChar) {
                    // Cek escaped single quote '' di SQL
                    if ($i + 1 < $len && $valuesSection[$i + 1] === $stringChar) {
                        $current .= $ch . $valuesSection[$i + 1];
                        $i++;
                        continue;
                    }
                    $inString = false;
                }
                $current .= $ch;
                continue;
            }

            if ($ch === "'" || $ch === '"') {
                $inString = true;
                $stringChar = $ch;
                $current .= $ch;
                continue;
            }

            if ($ch === '(') {
                if ($depth > 0) {
                    $current .= $ch;
                }
                $depth++;
                continue;
            }

            if ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    $tuples[] = $current;
                    $current = '';
                } elseif ($depth > 0) {
                    $current .= $ch;
                }
                continue;
            }

            if ($depth > 0) {
                $current .= $ch;
            }
        }

        return $tuples;
    }

    /**
     * Mem-parsing isi nilai di dalam satu tuple `val1, val2, 'val3', NULL`.
     *
     * @return array<int, mixed>
     */
    private function parseTupleValues(string $tupleStr): array
    {
        $values = [];
        $len = strlen($tupleStr);
        $inString = false;
        $stringChar = '';
        $token = '';
        $wasQuoted = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $tupleStr[$i];

            if ($inString) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $next = $tupleStr[$i + 1];
                    $token .= match ($next) {
                        'n' => "\n",
                        'r' => "\r",
                        '0' => "\0",
                        '\\', "'", '"' => $next,
                        default => $next,
                    };
                    $i++;
                    continue;
                }
                if ($ch === $stringChar) {
                    if ($i + 1 < $len && $tupleStr[$i + 1] === $stringChar) {
                        $token .= $stringChar;
                        $i++;
                        continue;
                    }
                    $inString = false;
                    continue;
                }
                $token .= $ch;
                continue;
            }

            if ($ch === "'" || $ch === '"') {
                $inString = true;
                $stringChar = $ch;
                $wasQuoted = true;
                $token = '';
                continue;
            }

            if ($ch === ',') {
                $values[] = $this->finalizeParsedToken($token, $wasQuoted);
                $token = '';
                $wasQuoted = false;
                continue;
            }

            if (! $wasQuoted) {
                $token .= $ch;
            }
        }

        if ($len > 0 || $wasQuoted) {
            $values[] = $this->finalizeParsedToken($token, $wasQuoted);
        }

        return $values;
    }

    private function finalizeParsedToken(string $rawToken, bool $wasQuoted): mixed
    {
        if ($wasQuoted) {
            return $rawToken;
        }

        $trimmed = trim($rawToken);
        if (strtoupper($trimmed) === 'NULL') {
            return null;
        }
        if (preg_match('/^-?\d+$/', $trimmed)) {
            return (int) $trimmed;
        }
        if (preg_match('/^-?\d+\.\d+$/', $trimmed)) {
            return (float) $trimmed;
        }

        return $trimmed;
    }

    /**
     * Mode `append`: Menambahkan / menggabungkan baris dari file .SQL ke database yang sudah ada
     * dengan pencocokan kunci unik alami dan pemetaan ulang ID relasi (foreign key) secara otomatis.
     *
     * @param array<string, array<int, array<string, mixed>>> $parsedByTable
     * @param array<string, int> $importedStats
     */
    private function executeAppendImport(array $parsedByTable, array &$importedStats): void
    {
        $idMap = [
            'master_bidang_studi' => [],
            'master_program_keahlian' => [],
            'master_konsentrasi_keahlian' => [],
            'master_tahun_pelajaran' => [],
            'master_mata_pelajaran' => [],
            'master_ekstrakurikuler' => [],
            'siswa' => [],
        ];

        // Helper untuk menyimpan tabel master berdasarkan kolom uniknya
        $upsertParentTable = function (
            string $tableName,
            array $uniqueCols,
            array $fkRemaps = []
        ) use ($parsedByTable, &$idMap, &$importedStats) {
            $rows = $parsedByTable[$tableName] ?? [];
            if (empty($rows) || ! Schema::hasTable($tableName)) {
                return;
            }

            $validCols = array_flip(Schema::getColumnListing($tableName));
            $count = 0;

            foreach ($rows as $rawRow) {
                $oldId = $rawRow['id'] ?? null;
                $row = array_intersect_key($rawRow, $validCols);

                // Remap foreign key jika ada
                foreach ($fkRemaps as $fkCol => $parentTable) {
                    if (! empty($row[$fkCol]) && isset($idMap[$parentTable][$row[$fkCol]])) {
                        $row[$fkCol] = $idMap[$parentTable][$row[$fkCol]];
                    }
                }

                // Cari apakah data sudah ada berdasarkan kolom unik
                $existing = null;
                foreach ($uniqueCols as $uCol) {
                    if (! empty($row[$uCol])) {
                        $existing = DB::table($tableName)->where($uCol, $row[$uCol])->first();
                        if ($existing) {
                            break;
                        }
                    }
                }

                $payload = $row;
                unset($payload['id']);

                if ($existing) {
                    DB::table($tableName)->where('id', $existing->id)->update($payload);
                    if ($oldId !== null) {
                        $idMap[$tableName][$oldId] = $existing->id;
                    }
                } else {
                    // Jika ID lama belum terpakai di DB, gunakan ID lama; jika sudah terpakai, biarkan auto-increment
                    if ($oldId !== null && ! DB::table($tableName)->where('id', $oldId)->exists()) {
                        $payload['id'] = $oldId;
                        DB::table($tableName)->insert($payload);
                        $idMap[$tableName][$oldId] = $oldId;
                    } else {
                        $newId = DB::table($tableName)->insertGetId($payload);
                        if ($oldId !== null) {
                            $idMap[$tableName][$oldId] = $newId;
                        }
                    }
                }
                $count++;
            }

            $importedStats[$tableName] = $count;
        };

        // 1. Master Data & Siswa (Parent tables)
        $upsertParentTable('master_bidang_studi', ['kode']);
        $upsertParentTable('master_program_keahlian', ['kode'], ['bidang_studi_id' => 'master_bidang_studi']);
        $upsertParentTable('master_konsentrasi_keahlian', ['kode_singkat'], ['program_keahlian_id' => 'master_program_keahlian']);
        $upsertParentTable('master_tahun_pelajaran', ['tahun_pelajaran']);
        $upsertParentTable('master_mata_pelajaran', ['kode_mapel']);
        $upsertParentTable('master_ekstrakurikuler', ['kode_ekskul']);
        $upsertParentTable('siswa', ['nis', 'nisn'], ['konsentrasi_keahlian_id' => 'master_konsentrasi_keahlian']);

        // 2. Tabel Nilai & Rekap Semester (Child tables)
        $upsertChildTable = function (
            string $tableName,
            array $compositeMatchCols,
            array $fkRemaps
        ) use ($parsedByTable, &$idMap, &$importedStats) {
            $rows = $parsedByTable[$tableName] ?? [];
            if (empty($rows) || ! Schema::hasTable($tableName)) {
                return;
            }

            $validCols = array_flip(Schema::getColumnListing($tableName));
            $count = 0;

            foreach ($rows as $rawRow) {
                $row = array_intersect_key($rawRow, $validCols);
                unset($row['id']);

                foreach ($fkRemaps as $fkCol => $parentTable) {
                    if (! empty($row[$fkCol]) && isset($idMap[$parentTable][$row[$fkCol]])) {
                        $row[$fkCol] = $idMap[$parentTable][$row[$fkCol]];
                    }
                }

                // Pastikan setiap siswa hanya memiliki 1 data nilai aktif per semester_ke
                $query = DB::table($tableName);
                foreach ($compositeMatchCols as $mCol) {
                    if (array_key_exists($mCol, $row)) {
                        $query->where($mCol, $row[$mCol]);
                    }
                }

                $existing = $query->first();
                if ($existing) {
                    DB::table($tableName)->where('id', $existing->id)->update($row);
                } else {
                    DB::table($tableName)->insert($row);
                }

                $count++;
            }

            $importedStats[$tableName] = $count;
        };

        $upsertChildTable(
            'nilai_akademik',
            ['siswa_id', 'mata_pelajaran_id', 'semester_ke'],
            [
                'siswa_id' => 'siswa',
                'mata_pelajaran_id' => 'master_mata_pelajaran',
                'tahun_pelajaran_id' => 'master_tahun_pelajaran',
            ]
        );

        $upsertChildTable(
            'nilai_ekstrakurikuler',
            ['siswa_id', 'ekstrakurikuler_id', 'semester_ke'],
            [
                'siswa_id' => 'siswa',
                'ekstrakurikuler_id' => 'master_ekstrakurikuler',
                'tahun_pelajaran_id' => 'master_tahun_pelajaran',
            ]
        );

        $upsertChildTable(
            'rekap_semester_siswa',
            ['siswa_id', 'semester_ke'],
            [
                'siswa_id' => 'siswa',
                'tahun_pelajaran_id' => 'master_tahun_pelajaran',
            ]
        );
    }
}

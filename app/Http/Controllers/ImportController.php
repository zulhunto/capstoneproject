<?php

namespace App\Http\Controllers;

use App\Models\MasterEkstrakurikuler;
use App\Models\MasterKonsentrasiKeahlian;
use App\Models\MasterMataPelajaran;
use App\Models\MasterTahunPelajaran;
use App\Models\NilaiAkademik;
use App\Models\NilaiEkstrakurikuler;
use App\Models\RekapSemesterSiswa;
use App\Models\Siswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ImportController extends Controller
{
    public function index(): Response
    {
        $tahunList = MasterTahunPelajaran::orderBy('tahun_pelajaran')->get();
        $jurusanList = MasterKonsentrasiKeahlian::orderBy('nama_konsentrasi')->get();
        $siswaIdentifiers = Siswa::select('id', 'nis', 'nisn', 'nama_lengkap', 'kelas_saat_ini', 'pasfoto_path')
            ->orderBy('nama_lengkap')
            ->get();

        return Inertia::render('Import/Index', [
            'tahunList' => $tahunList,
            'jurusanList' => $jurusanList,
            'siswaIdentifiers' => $siswaIdentifiers,
        ]);
    }

    public function downloadTemplateIdentitas(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Identitas Siswa');

        $headers = [
            'nis',
            'nisn',
            'nama_lengkap',
            'jenis_kelamin',
            'kode_jurusan',
            'kelas_saat_ini',
            'tempat_lahir',
            'tanggal_lahir',
            'warga_negara',
            'agama',
            'alamat_siswa',
            'nama_orang_tua',
            'pekerjaan_orang_tua',
            'alamat_orang_tua',
            'diterima_tanggal',
            'diterima_asal_sekolah',
            'diterima_nomor_sttb',
            'diterima_tanggal_sttb',
            'keluar_tanggal',
            'keluar_alasan',
            'tamat_nomor_sttb',
            'tamat_tanggal_sttb',
            'keterangan_lain_lain',
        ];

        // Header style
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E3A8A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];

        $col = 1;
        foreach ($headers as $header) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->getCell("{$colLetter}1")->setValue($header);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            $col++;
        }

        $sheet->getStyle('A1:W1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(25);

        // Sample Row
        $sample = [
            '25261001',
            '0081234567',
            'CONTOH SISWA BARU',
            'L',
            'TKJ',
            'X TKJ 1',
            'Bandung',
            '2008-05-20',
            'WNI',
            'Islam',
            'Jl. Soekarno Hatta No. 12, Bandung',
            'Budi Santoso',
            'Wiraswasta',
            'Jl. Soekarno Hatta No. 12, Bandung',
            '2025-07-14',
            'SMP Negeri 1 Bandung',
            'DN-02/DIK/2025/0001',
            '2025-06-25',
            '',
            '',
            '',
            '',
            'Catatan siswa jika ada',
        ];

        $col = 1;
        foreach ($sample as $val) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->setCellValueExplicit(
                "{$colLetter}2",
                $val,
                DataType::TYPE_STRING
            );
            $col++;
        }

        // Sheet 2: Referensi Kode Jurusan
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi Kode Jurusan');

        $refHeaders = ['KODE JURUSAN (Untuk Kolom kode_jurusan)', 'NAMA KONSENTRASI KEAHLIAN', 'PROGRAM KEAHLIAN'];
        $col = 1;
        foreach ($refHeaders as $h) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $refSheet->getCell("{$colLetter}1")->setValue($h);
            $refSheet->getColumnDimension($colLetter)->setAutoSize(true);
            $col++;
        }
        $refSheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        $refSheet->getRowDimension(1)->setRowHeight(25);

        $jurusans = MasterKonsentrasiKeahlian::with('programKeahlian')->orderBy('kode_singkat')->get();
        $r = 2;
        foreach ($jurusans as $j) {
            $refSheet->setCellValueExplicit("A{$r}", $j->kode_singkat, DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit("B{$r}", $j->nama_konsentrasi, DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit("C{$r}", $j->programKeahlian->nama_program ?? '-', DataType::TYPE_STRING);
            $r++;
        }

        $spreadsheet->setActiveSheetIndex(0);

        $response = new StreamedResponse(function () use ($spreadsheet) {
            if (ob_get_length()) {
                ob_end_clean();
            }
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="template_identitas_siswa.xlsx"');
        $response->headers->set('Cache-Control', 'max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'public');

        return $response;
    }

    public function downloadTemplateNilai(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Nilai Semester');

        $mapels = MasterMataPelajaran::orderBy('kelompok')->orderBy('no_urut')->get();
        $ekskuls = MasterEkstrakurikuler::orderBy('no_urut')->get();

        $headers = ['nis'];
        foreach ($mapels as $m) {
            $headers[] = $m->kode_mapel;
        }
        $headers[] = 'NILAI_PKL';
        foreach ($ekskuls as $e) {
            $headers[] = $e->kode_ekskul;
        }
        $headers = array_merge($headers, [
            'RANKING',
            'SAKIT_HARI',
            'IZIN_HARI',
            'TANPA_KABAR_HARI',
            'STATUS_KENAIKAN',
        ]);

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E3A8A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];

        $col = 1;
        foreach ($headers as $header) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->getCell("{$colLetter}1")->setValue($header);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            $col++;
        }

        $lastHeaderCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastHeaderCol}1")->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(25);

        // Isi 1 baris contoh (menggunakan NIS siswa pertama di DB jika ada, tanpa kolom nama_lengkap)
        $sampleNis = Siswa::orderBy('id')->value('nis') ?: '24251001';
        $sample = [(string) $sampleNis];
        foreach ($mapels as $mIdx => $m) {
            $sample[] = (string) (85 + ($mIdx % 8));
        }
        $sample[] = '88'; // NILAI_PKL
        foreach ($ekskuls as $eIdx => $e) {
            $sample[] = $eIdx % 2 === 0 ? 'A' : 'B';
        }
        $sample = array_merge($sample, ['1', '0', '0', '0', 'NAIK_TINGKAT']);

        $c = 1;
        foreach ($sample as $val) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValueExplicit("{$colLetter}2", (string) $val, DataType::TYPE_STRING);
            $c++;
        }

        // Sheet 2: Panduan & Kode Mapel / Ekskul
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Panduan & Kode Mapel');

        $refHeaders = ['KATEGORI', 'KODE HEADER KOLOM', 'NAMA MATA PELAJARAN / ATRIBUT', 'PETUNJUK PENGISIAN'];
        $col = 1;
        foreach ($refHeaders as $h) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $refSheet->getCell("{$colLetter}1")->setValue($h);
            $refSheet->getColumnDimension($colLetter)->setAutoSize(true);
            $col++;
        }
        $refSheet->getStyle('A1:D1')->applyFromArray($headerStyle);
        $refSheet->getRowDimension(1)->setRowHeight(25);

        $refData = [
            ['Identitas Kunci', 'nis', 'Nomor Induk Siswa (NIS)', 'Wajib diisi (Kunci pencocokan data nilai siswa)'],
        ];
        foreach ($mapels as $m) {
            $refData[] = ['Mata Pelajaran', $m->kode_mapel, $m->nama_mapel, 'Angka bulat/desimal (0 - 100)'];
        }
        foreach ($ekskuls as $e) {
            $refData[] = ['Ekstrakurikuler', $e->kode_ekskul, $e->nama_ekskul, 'Predikat: A (Sangat Baik), B (Baik), C (Cukup), D (Kurang)'];
        }
        $refData[] = ['Praktik Kerja Lapangan', 'NILAI_PKL', 'Nilai PKL Siswa', 'Angka (contoh: 88) atau predikat'];
        $refData[] = ['Peringkat', 'RANKING', 'Peringkat Kelas Semester Ini', 'Angka bulat (contoh: 1, 2, 3, dst)'];
        $refData[] = ['Kehadiran', 'SAKIT_HARI', 'Jumlah Hari Sakit', 'Angka bulat (contoh: 0, 1, 2)'];
        $refData[] = ['Kehadiran', 'IZIN_HARI', 'Jumlah Hari Izin', 'Angka bulat (contoh: 0, 1, 2)'];
        $refData[] = ['Kehadiran', 'TANPA_KABAR_HARI', 'Jumlah Hari Alpa / Tanpa Keterangan', 'Angka bulat (contoh: 0, 1, 2)'];
        $refData[] = ['Status Kenaikan', 'STATUS_KENAIKAN', 'Keputusan Kenaikan / Kelulusan', 'Pilihan: NAIK_TINGKAT, TIDAK_NAIK, LULUS'];

        $r = 2;
        foreach ($refData as $item) {
            $refSheet->setCellValueExplicit("A{$r}", $item[0], DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit("B{$r}", $item[1], DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit("C{$r}", $item[2], DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit("D{$r}", $item[3], DataType::TYPE_STRING);
            $r++;
        }

        $spreadsheet->setActiveSheetIndex(0);

        $response = new StreamedResponse(function () use ($spreadsheet) {
            if (ob_get_length()) {
                ob_end_clean();
            }
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="template_nilai_semester.xlsx"');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    public function importIdentitas(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:20480',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value instanceof UploadedFile) {
                        $ext = strtolower($value->getClientOriginalExtension());
                        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                            $fail('Berkas harus berformat Excel (.xlsx, .xls) atau .csv.');
                        }
                    }
                },
            ],
        ]);

        $file = $request->file('file');
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();

        if ($highestRow < 2) {
            return redirect()->back()->with('error', 'File Excel kosong atau tidak memiliki data.');
        }

        // Cache Jurusan map (kode_singkat -> id)
        $jurusanMap = MasterKonsentrasiKeahlian::pluck('id', 'kode_singkat')
            ->mapWithKeys(fn ($id, $code) => [strtoupper(trim($code)) => $id])
            ->toArray();

        $successCount = 0;
        $failedCount = 0;
        $errorLogs = [];

        $parseDate = function ($val) {
            if (empty($val)) {
                return null;
            }
            if (is_numeric($val)) {
                try {
                    return Date::excelToDateTimeObject((float) $val)->format('Y-m-d');
                } catch (\Throwable $e) {
                    return null;
                }
            }
            $clean = trim((string) $val);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
                return $clean;
            }
            $time = strtotime($clean);
            return $time ? date('Y-m-d', $time) : null;
        };

        // Process in chunks of 100 rows to ensure fast memory performance
        $chunkSize = 100;
        $allRows = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $nis = trim((string) $sheet->getCell("A{$row}")->getValue());
            $nisn = trim((string) $sheet->getCell("B{$row}")->getValue());
            $nama = trim((string) $sheet->getCell("C{$row}")->getValue());

            // Skip completely empty trailing rows
            if ($nis === '' && $nisn === '' && $nama === '') {
                continue;
            }

            if ($nis === '') {
                $failedCount++;
                $errorLogs[] = [
                    'row' => $row,
                    'nisn' => $nisn ?: '-',
                    'message' => 'Kolom NIS wajib diisi.',
                ];
                continue;
            }

            if ($nisn === '') {
                $failedCount++;
                $errorLogs[] = [
                    'row' => $row,
                    'nisn' => '-',
                    'message' => 'Kolom NISN wajib diisi sebagai kunci identifikasi.',
                ];
                continue;
            }

            if ($nama === '') {
                $failedCount++;
                $errorLogs[] = [
                    'row' => $row,
                    'nisn' => $nisn,
                    'message' => 'Kolom Nama Lengkap wajib diisi.',
                ];
                continue;
            }

            $jkRaw = strtoupper(trim((string) $sheet->getCell("D{$row}")->getValue()));
            $jk = in_array($jkRaw, ['L', 'P'], true) ? $jkRaw : 'L';

            $kodeJurusan = strtoupper(trim((string) $sheet->getCell("E{$row}")->getValue()));
            $jurusanId = $jurusanMap[$kodeJurusan] ?? null;

            $data = [
                'nis' => $nis,
                'nisn' => $nisn,
                'nama_lengkap' => $nama,
                'jenis_kelamin' => $jk,
                'konsentrasi_keahlian_id' => $jurusanId,
                'kelas_saat_ini' => trim((string) $sheet->getCell("F{$row}")->getValue()) ?: null,
                'tempat_lahir' => trim((string) $sheet->getCell("G{$row}")->getValue()) ?: null,
                'tanggal_lahir' => $parseDate($sheet->getCell("H{$row}")->getValue()),
                'warga_negara' => trim((string) $sheet->getCell("I{$row}")->getValue()) ?: 'WNI',
                'agama' => trim((string) $sheet->getCell("J{$row}")->getValue()) ?: null,
                'alamat_siswa' => trim((string) $sheet->getCell("K{$row}")->getValue()) ?: null,
                'nama_orang_tua' => trim((string) $sheet->getCell("L{$row}")->getValue()) ?: null,
                'pekerjaan_orang_tua' => trim((string) $sheet->getCell("M{$row}")->getValue()) ?: null,
                'alamat_orang_tua' => trim((string) $sheet->getCell("N{$row}")->getValue()) ?: null,
                'diterima_tanggal' => $parseDate($sheet->getCell("O{$row}")->getValue()),
                'diterima_asal_sekolah' => trim((string) $sheet->getCell("P{$row}")->getValue()) ?: null,
                'diterima_nomor_sttb' => trim((string) $sheet->getCell("Q{$row}")->getValue()) ?: null,
                'diterima_tanggal_sttb' => $parseDate($sheet->getCell("R{$row}")->getValue()),
                'keluar_tanggal' => $parseDate($sheet->getCell("S{$row}")->getValue()),
                'keluar_alasan' => trim((string) $sheet->getCell("T{$row}")->getValue()) ?: null,
                'tamat_nomor_sttb' => trim((string) $sheet->getCell("U{$row}")->getValue()) ?: null,
                'tamat_tanggal_sttb' => $parseDate($sheet->getCell("V{$row}")->getValue()),
                'keterangan_lain_lain' => trim((string) $sheet->getCell("W{$row}")->getValue()) ?: null,
                'status_siswa' => 'AKTIF',
                'updated_at' => now(),
            ];

            if ($data['tamat_nomor_sttb'] || $data['tamat_tanggal_sttb']) {
                $data['status_siswa'] = 'TAMAT';
            } elseif ($data['keluar_tanggal'] || $data['keluar_alasan']) {
                $data['status_siswa'] = 'KELUAR';
            }

            $allRows[] = $data;
        }

        // Execute Batch Upsert Berdasarkan NIS (Nomor Induk Siswa)
        foreach (array_chunk($allRows, $chunkSize) as $chunk) {
            try {
                Siswa::upsert(
                    $chunk,
                    ['nis'],
                    [
                        'nisn',
                        'nama_lengkap',
                        'jenis_kelamin',
                        'konsentrasi_keahlian_id',
                        'kelas_saat_ini',
                        'tempat_lahir',
                        'tanggal_lahir',
                        'warga_negara',
                        'agama',
                        'alamat_siswa',
                        'nama_orang_tua',
                        'pekerjaan_orang_tua',
                        'alamat_orang_tua',
                        'diterima_tanggal',
                        'diterima_asal_sekolah',
                        'diterima_nomor_sttb',
                        'diterima_tanggal_sttb',
                        'keluar_tanggal',
                        'keluar_alasan',
                        'tamat_nomor_sttb',
                        'tamat_tanggal_sttb',
                        'keterangan_lain_lain',
                        'status_siswa',
                        'updated_at',
                    ]
                );
                $successCount += count($chunk);
            } catch (\Throwable $e) {
                // If batch fails, fallback to row by row for this chunk to isolate errors
                foreach ($chunk as $singleRow) {
                    try {
                        Siswa::updateOrCreate(['nis' => $singleRow['nis']], $singleRow);
                        $successCount++;
                    } catch (\Throwable $rowEx) {
                        $failedCount++;
                        $errorLogs[] = [
                            'row' => '-',
                            'nisn' => $singleRow['nis'],
                            'message' => 'Gagal menyimpan: ' . $rowEx->getMessage(),
                        ];
                    }
                }
            }
        }

        $msg = "Import Identitas Selesai. {$successCount} data berhasil diproses.";
        if ($failedCount > 0) {
            $msg .= " {$failedCount} data gagal/dilewati.";
        }

        return redirect()->back()
            ->with('success', $msg)
            ->with('import_errors', $errorLogs);
    }

    /**
     * Endpoint pra-validasi (inspeksi) berkas Excel Nilai sebelum diimpor.
     * Mengecek kecocokan NISN siswa di database serta keabsahan angka nilai.
     */
    public function inspectNilai(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return response()->json([
                'error' => "Tipe berkas (.{$ext}) tidak didukung. Gunakan format Excel (.xlsx, .xls) atau .csv.",
            ], 422);
        }

        try {
            $analysis = $this->analyzeNilaiSpreadsheet($file);

            return response()->json([
                'valid_rows' => array_map(fn ($r) => [
                    'row' => $r['row'],
                    'nisn' => $r['nisn'],
                    'nis' => $r['nis'],
                    'db_name' => $r['db_name'],
                    'kelas' => $r['kelas'],
                    'grade_count' => $r['grade_count'],
                    'rata_rata' => $r['rata_rata'],
                ], $analysis['valid_rows']),
                'unregistered_nisn_rows' => $analysis['unregistered_nisn_rows'],
                'invalid_grade_rows' => $analysis['invalid_grade_rows'],
                'total_rows' => $analysis['total_rows'],
                'detected_mapel_count' => $analysis['detected_mapel_count'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Gagal membaca berkas Excel: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function importNilai(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:20480',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value instanceof UploadedFile) {
                        $ext = strtolower($value->getClientOriginalExtension());
                        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                            $fail('Berkas nilai harus berformat Excel (.xlsx, .xls) atau .csv.');
                        }
                    }
                },
            ],
            'tahun_pelajaran_id' => ['required', 'exists:master_tahun_pelajaran,id'],
            'semester_ke' => ['required', 'integer', 'between:1,10'],
        ]);

        $tahunId = (int) $request->tahun_pelajaran_id;
        $semesterKe = (int) $request->semester_ke;

        $file = $request->file('file');
        try {
            $analysis = $this->analyzeNilaiSpreadsheet($file);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal membaca file Excel: ' . $e->getMessage());
        }

        if ($analysis['total_rows'] === 0) {
            return redirect()->back()->with('error', 'File Excel kosong atau tidak memiliki baris data nilai siswa.');
        }

        if ($analysis['detected_mapel_count'] === 0) {
            return redirect()->back()->with('error', 'Format kolom mata pelajaran pada baris pertama (Header) tidak dikenali. Silakan gunakan Template Nilai resmi.');
        }

        $rowsToSave = $analysis['valid_rows'];

        $errorLogs = [];
        foreach ($analysis['unregistered_nisn_rows'] as $ur) {
            $errorLogs[] = [
                'row' => $ur['row'],
                'nisn' => $ur['nisn'],
                'message' => $ur['message'],
            ];
        }
        foreach ($analysis['invalid_grade_rows'] as $ig) {
            $errorLogs[] = [
                'row' => $ig['row'],
                'nisn' => $ig['nisn'],
                'message' => implode('; ', $ig['errors']),
            ];
        }

        if (count($rowsToSave) === 0) {
            return redirect()->back()
                ->with('error', 'Tidak ada data nilai siswa yang dapat disimpan karena NIS tidak terdaftar di Direktori Siswa.')
                ->with('import_errors', $errorLogs)
                ->with('nilai_inspection_issues', [
                    'unregistered_nisn_rows' => $analysis['unregistered_nisn_rows'],
                    'invalid_grade_rows' => $analysis['invalid_grade_rows'],
                ]);
        }

        $now = now();
        $allAkademik = [];
        $allEkskul = [];
        $allRekap = [];
        $touchedSiswaIds = [];

        foreach ($rowsToSave as $rowItem) {
            $siswaId = $rowItem['siswa_id'];
            $touchedSiswaIds[] = $siswaId;

            foreach ($rowItem['akademik_items'] as $ak) {
                $allAkademik[] = [
                    'siswa_id' => $siswaId,
                    'mata_pelajaran_id' => $ak['mata_pelajaran_id'],
                    'tahun_pelajaran_id' => $tahunId,
                    'semester_ke' => $semesterKe,
                    'nilai_angka' => $ak['nilai_angka'],
                    'keterangan' => 'Tuntas',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach ($rowItem['ekskul_items'] as $ek) {
                $allEkskul[] = [
                    'siswa_id' => $siswaId,
                    'ekstrakurikuler_id' => $ek['ekstrakurikuler_id'],
                    'tahun_pelajaran_id' => $tahunId,
                    'semester_ke' => $semesterKe,
                    'nilai_predikat' => $ek['nilai_predikat'],
                    'keterangan' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $rekap = $rowItem['rekap_data'];
            $allRekap[] = [
                'siswa_id' => $siswaId,
                'tahun_pelajaran_id' => $tahunId,
                'semester_ke' => $semesterKe,
                'nilai_pkl' => $rekap['nilai_pkl'],
                'keterangan_pkl' => null,
                'jumlah_nilai' => $rekap['jumlah_nilai'],
                'nilai_rata_rata' => $rekap['nilai_rata_rata'],
                'ranking' => $rekap['ranking'],
                'sakit_hari' => $rekap['sakit_hari'],
                'izin_hari' => $rekap['izin_hari'],
                'tanpa_kabar_hari' => $rekap['tanpa_kabar_hari'],
                'jumlah_absen_hari' => $rekap['jumlah_absen_hari'],
                'status_kenaikan' => $rekap['status_kenaikan'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Execute batch upserts: pastikan hanya semester yang dipilih ($semesterKe) yang diperbarui,
        // dan hapus data lama pada semester yang sama jika sebelumnya pernah tersimpan di Tahun Pelajaran berbeda.
        DB::transaction(function () use ($allAkademik, $allEkskul, $allRekap, $touchedSiswaIds, $semesterKe, $now) {
            $uniqueSiswaIds = array_values(array_unique($touchedSiswaIds));

            if (count($uniqueSiswaIds) > 0) {
                NilaiAkademik::whereIn('siswa_id', $uniqueSiswaIds)
                    ->where('semester_ke', $semesterKe)
                    ->delete();

                NilaiEkstrakurikuler::whereIn('siswa_id', $uniqueSiswaIds)
                    ->where('semester_ke', $semesterKe)
                    ->delete();

                RekapSemesterSiswa::whereIn('siswa_id', $uniqueSiswaIds)
                    ->where('semester_ke', $semesterKe)
                    ->delete();
            }

            foreach (array_chunk($allAkademik, 200) as $chunk) {
                NilaiAkademik::upsert(
                    $chunk,
                    ['siswa_id', 'tahun_pelajaran_id', 'mata_pelajaran_id', 'semester_ke'],
                    ['nilai_angka', 'keterangan', 'updated_at']
                );
            }

            foreach (array_chunk($allEkskul, 200) as $chunk) {
                NilaiEkstrakurikuler::upsert(
                    $chunk,
                    ['siswa_id', 'tahun_pelajaran_id', 'ekstrakurikuler_id', 'semester_ke'],
                    ['nilai_predikat', 'keterangan', 'updated_at']
                );
            }

            foreach (array_chunk($allRekap, 200) as $chunk) {
                RekapSemesterSiswa::upsert(
                    $chunk,
                    ['siswa_id', 'tahun_pelajaran_id', 'semester_ke'],
                    [
                        'nilai_pkl',
                        'keterangan_pkl',
                        'jumlah_nilai',
                        'nilai_rata_rata',
                        'ranking',
                        'sakit_hari',
                        'izin_hari',
                        'tanpa_kabar_hari',
                        'jumlah_absen_hari',
                        'status_kenaikan',
                        'updated_at',
                    ]
                );
            }

            if (count($uniqueSiswaIds) > 0) {
                Siswa::whereIn('id', $uniqueSiswaIds)->update(['updated_at' => $now]);
            }
        });

        $successCount = count($rowsToSave);
        $failedCount = count($errorLogs);
        $tahunObj = MasterTahunPelajaran::find($tahunId);
        $tpLabel = $tahunObj ? " (T.P. {$tahunObj->tahun_pelajaran})" : '';

        $msg = "Import Nilai Semester {$semesterKe}{$tpLabel} selesai. {$successCount} data nilai siswa berhasil disimpan.";
        if ($failedCount > 0) {
            $msg .= " {$failedCount} baris dilewati karena tidak sesuai.";
        }

        return redirect()->back()
            ->with('success', $msg)
            ->with('import_errors', $errorLogs);
    }

    /**
     * Membaca berkas Excel Nilai, mencocokkan NISN & Nama Siswa dengan Database,
     * serta memvalidasi seluruh kolom nilai mata pelajaran, ekskul, PKL, dan absensi.
     */
    private function analyzeNilaiSpreadsheet(UploadedFile $file): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();

        if ($highestRow < 2) {
            return [
                'valid_rows' => [],
                'name_mismatch_rows' => [],
                'unregistered_nisn_rows' => [],
                'invalid_grade_rows' => [],
                'total_rows' => 0,
                'detected_mapel_count' => 0,
            ];
        }

        // Build flexible subject lookup (matches both kode_mapel and nama_mapel, case-insensitive)
        $allMapel = MasterMataPelajaran::orderBy('kelompok')->orderBy('no_urut')->get();
        $mapelLookup = [];
        foreach ($allMapel as $m) {
            $codeKey = strtoupper(trim($m->kode_mapel));
            $nameKey = strtoupper(trim($m->nama_mapel));
            $mapelLookup[$codeKey] = $m;
            $mapelLookup[$nameKey] = $m;
        }

        // Build flexible ekskul lookup (matches kode_ekskul, nama_ekskul, and EKSKUL_<kode>)
        $allEkskul = MasterEkstrakurikuler::orderBy('no_urut')->get();
        $ekskulLookup = [];
        foreach ($allEkskul as $e) {
            $codeKey = strtoupper(trim($e->kode_ekskul));
            $nameKey = strtoupper(trim($e->nama_ekskul));
            $ekskulLookup[$codeKey] = $e;
            $ekskulLookup[$nameKey] = $e;
            if (! str_starts_with($codeKey, 'EKSKUL_')) {
                $ekskulLookup['EKSKUL_' . $codeKey] = $e;
            }
        }

        // Build student lookup maps by NISN, NIS, and normalized Name
        $allSiswa = Siswa::select('id', 'nis', 'nisn', 'nama_lengkap', 'kelas_saat_ini')->get();
        $siswaByNisn = [];
        $siswaByNis = [];
        $siswaByName = [];

        $normalizeName = function (string $name): string {
            // Strip optional template placeholder suffix if present and normalize spaces
            $clean = preg_replace('/\s*\(Hanya Referensi\)\s*/i', '', $name);
            $clean = preg_replace('/\s+/', ' ', trim((string) $clean));

            return mb_strtoupper($clean);
        };

        foreach ($allSiswa as $s) {
            if ($s->nisn) {
                $siswaByNisn[strtoupper(trim((string) $s->nisn))] = $s;
            }
            if ($s->nis) {
                $siswaByNis[strtoupper(trim((string) $s->nis))] = $s;
            }
            if ($s->nama_lengkap) {
                $siswaByName[$normalizeName($s->nama_lengkap)] = $s;
            }
        }

        // Parse header row (Row 1)
        $headerColMap = [];
        $mapelColumns = []; // colLetter => MasterMataPelajaran
        $ekskulColumns = []; // colLetter => MasterEkstrakurikuler

        $highestColumn = $sheet->getHighestColumn();
        $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

        $reservedHeaders = [
            'NISN', 'NIS', 'NAMA_LENGKAP', 'NAMA', 'NAMA SISWA', 'NAMA LENGKAP',
            'NILAI_PKL', 'PKL', 'RANKING', 'PERINGKAT',
            'SAKIT_HARI', 'SAKIT', 'IZIN_HARI', 'IZIN',
            'TANPA_KABAR_HARI', 'TANPA_KABAR', 'ALPA', 'ALPHA',
            'STATUS_KENAIKAN', 'STATUS',
        ];

        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $rawHeader = trim((string) $sheet->getCell("{$colLetter}1")->getValue());
            $upperHeader = strtoupper($rawHeader);

            if ($upperHeader === '') {
                continue;
            }

            $headerColMap[$upperHeader] = $colLetter;

            if (! in_array($upperHeader, $reservedHeaders, true)) {
                if (isset($mapelLookup[$upperHeader])) {
                    $mapelColumns[$colLetter] = $mapelLookup[$upperHeader];
                } elseif (isset($ekskulLookup[$upperHeader])) {
                    $ekskulColumns[$colLetter] = $ekskulLookup[$upperHeader];
                }
            }
        }

        $nisCol = $headerColMap['NIS'] ?? $headerColMap['NISN'] ?? 'A';

        $validRows = [];
        $unregisteredNisnRows = [];
        $invalidGradeRows = [];
        $totalDataRows = 0;

        for ($row = 2; $row <= $highestRow; $row++) {
            $rawNisCell = $sheet->getCell("{$nisCol}{$row}");
            $rawNisVal = $rawNisCell->getFormattedValue();
            if ($rawNisVal === '' || $rawNisVal === null) {
                $rawNisVal = (string) $rawNisCell->getValue();
            }
            $nis = trim((string) $rawNisVal);
            // Strip trailing .0 if Excel formatted integer as float
            if (preg_match('/^\d+\.0+$/', $nis)) {
                $nis = preg_replace('/\.0+$/', '', $nis);
            }

            // Check if the entire row is completely blank
            if ($nis === '') {
                $hasAnyScore = false;
                foreach ($mapelColumns as $colL => $mObj) {
                    $v = trim((string) $sheet->getCell("{$colL}{$row}")->getValue());
                    if ($v !== '') {
                        $hasAnyScore = true;
                        break;
                    }
                }
                if (! $hasAnyScore) {
                    continue;
                }
            }

            $totalDataRows++;

            // 1. Resolve student purely by NIS
            $upperNis = strtoupper($nis);
            $matchedSiswa = null;

            if ($upperNis !== '') {
                $matchedSiswa = $siswaByNis[$upperNis] ?? null;
            }

            if (! $matchedSiswa) {
                $msg = $nis === ''
                    ? "Baris {$row}: Kolom NIS kosong."
                    : "Baris {$row}: Siswa dengan NIS '{$nis}' tidak terdaftar di Direktori Siswa.";

                $unregisteredNisnRows[] = [
                    'row' => $row,
                    'nis' => $nis ?: '(Kosong)',
                    'nisn' => $nis ?: '(Kosong)',
                    'message' => $msg,
                ];

                continue;
            }

            // 2. Parse and validate all subject grades, ekskul, PKL, ranking, and absensi for this row
            $akademikItems = [];
            $ekskulItems = [];
            $rowErrors = [];
            $totalNilai = 0.0;
            $countNilai = 0;

            foreach ($mapelColumns as $colL => $mapelObj) {
                $cell = $sheet->getCell("{$colL}{$row}");
                try {
                    $rawVal = $cell->getCalculatedValue();
                } catch (\Throwable) {
                    $rawVal = $cell->getValue();
                }

                if ($rawVal === null || trim((string) $rawVal) === '' || trim((string) $rawVal) === '-') {
                    continue;
                }

                $cleanNumberStr = str_replace(',', '.', trim((string) $rawVal));
                if (! is_numeric($cleanNumberStr)) {
                    $rowErrors[] = "{$mapelObj->kode_mapel} ({$mapelObj->nama_mapel}): Nilai '{$rawVal}' bukan angka yang valid";

                    continue;
                }

                $nilaiFloat = (float) $cleanNumberStr;
                if ($nilaiFloat < 0 || $nilaiFloat > 100) {
                    $rowErrors[] = "{$mapelObj->kode_mapel}: Nilai '{$nilaiFloat}' di luar rentang 0 - 100";

                    continue;
                }

                $totalNilai += $nilaiFloat;
                $countNilai++;
                $akademikItems[] = [
                    'mata_pelajaran_id' => $mapelObj->id,
                    'nilai_angka' => round($nilaiFloat, 2),
                ];
            }

            foreach ($ekskulColumns as $colL => $ekskulObj) {
                $rawVal = trim((string) $sheet->getCell("{$colL}{$row}")->getValue());
                if ($rawVal !== '' && $rawVal !== '-') {
                    $ekskulItems[] = [
                        'ekstrakurikuler_id' => $ekskulObj->id,
                        'nilai_predikat' => $rawVal,
                    ];
                }
            }

            // PKL
            $pklCol = $headerColMap['NILAI_PKL'] ?? $headerColMap['PKL'] ?? null;
            $nilaiPkl = null;
            if ($pklCol) {
                $rawPkl = trim((string) $sheet->getCell("{$pklCol}{$row}")->getValue());
                $nilaiPkl = ($rawPkl !== '' && $rawPkl !== '-') ? $rawPkl : null;
            }

            // Ranking
            $rankCol = $headerColMap['RANKING'] ?? $headerColMap['PERINGKAT'] ?? null;
            $ranking = null;
            if ($rankCol) {
                $rawRank = trim((string) $sheet->getCell("{$rankCol}{$row}")->getValue());
                $ranking = is_numeric($rawRank) ? max(1, (int) $rawRank) : null;
            }

            // Absensi
            $sakitCol = $headerColMap['SAKIT_HARI'] ?? $headerColMap['SAKIT'] ?? null;
            $izinCol = $headerColMap['IZIN_HARI'] ?? $headerColMap['IZIN'] ?? null;
            $alpaCol = $headerColMap['TANPA_KABAR_HARI'] ?? $headerColMap['TANPA_KABAR'] ?? $headerColMap['ALPA'] ?? $headerColMap['ALPHA'] ?? null;

            $sakit = $sakitCol ? max(0, (int) $sheet->getCell("{$sakitCol}{$row}")->getValue()) : 0;
            $izin = $izinCol ? max(0, (int) $sheet->getCell("{$izinCol}{$row}")->getValue()) : 0;
            $alpa = $alpaCol ? max(0, (int) $sheet->getCell("{$alpaCol}{$row}")->getValue()) : 0;
            $jumlahAbsen = $sakit + $izin + $alpa;

            // Status Kenaikan
            $statusCol = $headerColMap['STATUS_KENAIKAN'] ?? $headerColMap['STATUS'] ?? null;
            $statusKenaikan = null;
            if ($statusCol) {
                $rawStatus = strtoupper(trim((string) $sheet->getCell("{$statusCol}{$row}")->getValue()));
                if ($rawStatus === 'TINGGAL_KELAS' || $rawStatus === 'TIDAK NAIK') {
                    $rawStatus = 'TIDAK_NAIK';
                } elseif ($rawStatus === 'NAIK TINGKAT' || $rawStatus === 'NAIK') {
                    $rawStatus = 'NAIK_TINGKAT';
                }
                if (in_array($rawStatus, ['NAIK_TINGKAT', 'TIDAK_NAIK', 'LULUS'], true)) {
                    $statusKenaikan = $rawStatus;
                }
            }

            if ($countNilai === 0 && count($ekskulItems) === 0 && $nilaiPkl === null) {
                $rowErrors[] = 'Tidak ada satu pun nilai mata pelajaran, ekskul, atau PKL yang diisi pada baris ini';
            }

            if (count($rowErrors) > 0) {
                $invalidGradeRows[] = [
                    'row' => $row,
                    'nis' => $matchedSiswa->nis,
                    'nisn' => $matchedSiswa->nis,
                    'db_name' => $matchedSiswa->nama_lengkap,
                    'errors' => $rowErrors,
                ];

                continue;
            }

            $rataRata = $countNilai > 0 ? round($totalNilai / $countNilai, 2) : null;

            $validRows[] = [
                'row' => $row,
                'siswa_id' => $matchedSiswa->id,
                'nis' => $matchedSiswa->nis,
                'nisn' => $matchedSiswa->nis,
                'db_name' => $matchedSiswa->nama_lengkap,
                'kelas' => $matchedSiswa->kelas_saat_ini,
                'grade_count' => $countNilai,
                'rata_rata' => $rataRata,
                'akademik_items' => $akademikItems,
                'ekskul_items' => $ekskulItems,
                'rekap_data' => [
                    'nilai_pkl' => $nilaiPkl,
                    'jumlah_nilai' => $countNilai > 0 ? round($totalNilai, 2) : null,
                    'nilai_rata_rata' => $rataRata,
                    'ranking' => $ranking,
                    'sakit_hari' => $sakit,
                    'izin_hari' => $izin,
                    'tanpa_kabar_hari' => $alpa,
                    'jumlah_absen_hari' => $jumlahAbsen,
                    'status_kenaikan' => $statusKenaikan,
                ],
            ];
        }

        return [
            'valid_rows' => $validRows,
            'unregistered_nisn_rows' => $unregisteredNisnRows,
            'invalid_grade_rows' => $invalidGradeRows,
            'total_rows' => $totalDataRows,
            'detected_mapel_count' => count($mapelColumns),
        ];
    }

    public function uploadZipFoto(Request $request): RedirectResponse
    {
        $request->validate([
            'zip_file' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'overwrite_existing' => ['nullable', 'boolean'],
        ]);

        $overwriteExisting = $request->boolean('overwrite_existing', true);
        $file = $request->file('zip_file');
        $zip = new ZipArchive();

        if ($zip->open($file->getRealPath()) !== true) {
            return redirect()->back()->with('error', 'Gagal membuka file ZIP. Pastikan file tidak rusak.');
        }

        // Ensure pasfoto directory exists
        Storage::disk('public')->makeDirectory('pasfoto');

        // Build lookup maps for BOTH NIS and NISN (case-insensitive trimmed)
        $allSiswa = Siswa::select('id', 'nis', 'nisn', 'nama_lengkap', 'pasfoto_path')->get();
        $siswaByNisn = [];
        $siswaByNis = [];
        foreach ($allSiswa as $s) {
            if ($s->nisn) {
                $siswaByNisn[strtoupper(trim($s->nisn))] = $s;
            }
            if ($s->nis) {
                $siswaByNis[strtoupper(trim($s->nis))] = $s;
            }
        }

        $matchedCount = 0;
        $replacedCount = 0;
        $skippedExistingCount = 0;
        $unmatchedFiles = [];
        $invalidTypeFiles = [];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            // Skip directories and Mac OSX / Windows system metadata artifacts
            $basename = basename($filename);
            if (
                str_ends_with($filename, '/') ||
                str_contains($filename, '__MACOSX') ||
                str_starts_with($basename, '.') ||
                in_array(strtolower($basename), ['thumbs.db', 'desktop.ini'], true)
            ) {
                continue;
            }

            $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
            $identifier = trim((string) pathinfo($basename, PATHINFO_FILENAME));

            // 1. Check if file extension is an allowed photo format
            if (! in_array($ext, $allowedExtensions, true)) {
                $extLabel = $ext !== '' ? ".{$ext}" : 'Tanpa Ekstensi';
                $invalidTypeFiles[] = [
                    'file' => $basename,
                    'identifier' => $identifier ?: '-',
                    'ext' => strtoupper($extLabel),
                    'message' => "Tipe file '{$extLabel}' pada berkas '{$basename}' keliru/tidak didukung. Gunakan format foto JPG, JPEG, PNG, atau WEBP.",
                ];

                continue;
            }

            // 2. Read stream and verify actual image binary signature / content
            $stream = $zip->getStream($filename);
            if (! $stream) {
                $invalidTypeFiles[] = [
                    'file' => $basename,
                    'identifier' => $identifier ?: '-',
                    'ext' => strtoupper(".{$ext}"),
                    'message' => "Berkas '{$basename}' tidak dapat dibaca atau rusak di dalam arsip ZIP.",
                ];

                continue;
            }

            $rawContents = stream_get_contents($stream);
            fclose($stream);

            if ($rawContents === false || strlen($rawContents) === 0 || ! $this->isValidImageBinary($rawContents)) {
                $invalidTypeFiles[] = [
                    'file' => $basename,
                    'identifier' => $identifier ?: '-',
                    'ext' => strtoupper(".{$ext}") . ' (Bukan Gambar Valid)',
                    'message' => "Isi berkas '{$basename}' keliru atau bukan file gambar yang valid (rusak/format palsu).",
                ];

                continue;
            }

            // 3. Match identifier against NIS or NISN
            $lookupKey = strtoupper($identifier);
            $matchedSiswa = $siswaByNisn[$lookupKey] ?? $siswaByNis[$lookupKey] ?? null;

            if ($matchedSiswa) {
                $hasExistingPhoto = ! empty($matchedSiswa->pasfoto_path);

                // If user chose NOT to overwrite existing photos and student already has a photo, skip it
                if ($hasExistingPhoto && ! $overwriteExisting) {
                    $skippedExistingCount++;

                    continue;
                }

                // Compress & resize image on server (fallback if not already compressed)
                [$finalBinary, $finalExt] = $this->compressPasfotoBinary($rawContents, $ext);

                $fileKey = $matchedSiswa->nisn ?: $matchedSiswa->nis;
                $targetPath = "pasfoto/{$fileKey}.{$finalExt}";

                // Remove old photo if path was different so orphan files do not accumulate
                if ($hasExistingPhoto && $matchedSiswa->pasfoto_path !== $targetPath && Storage::disk('public')->exists($matchedSiswa->pasfoto_path)) {
                    Storage::disk('public')->delete($matchedSiswa->pasfoto_path);
                }

                Storage::disk('public')->put($targetPath, $finalBinary);

                $matchedSiswa->update([
                    'pasfoto_path' => $targetPath,
                ]);
                $matchedCount++;
                if ($hasExistingPhoto) {
                    $replacedCount++;
                }
            } else {
                // NEVER save unregistered photos to storage; record them for the modal notification
                $unmatchedFiles[] = [
                    'file' => $basename,
                    'identifier' => $identifier,
                    'nisn' => $identifier,
                    'message' => "NIS / NISN '{$identifier}' (berkas: {$basename}) tidak terdaftar di data siswa.",
                ];
            }
        }

        $zip->close();

        $msg = "Upload ZIP selesai. {$matchedCount} pasfoto siswa berhasil dikompres dan dipasangkan";
        if ($replacedCount > 0) {
            $msg .= " ({$replacedCount} foto lama digantikan)";
        }
        $msg .= '.';

        if ($skippedExistingCount > 0) {
            $msg .= " {$skippedExistingCount} foto dilewati karena siswa sudah memiliki pasfoto sebelumnya.";
        }
        if (count($invalidTypeFiles) > 0) {
            $msg .= ' ' . count($invalidTypeFiles) . ' berkas ditolak karena tipe file keliru.';
        }
        if (count($unmatchedFiles) > 0) {
            $msg .= ' ' . count($unmatchedFiles) . ' foto diabaikan karena NIS/NISN tidak terdaftar.';
        }

        return redirect()->back()
            ->with('success', $msg)
            ->with('import_errors', array_merge($invalidTypeFiles, $unmatchedFiles))
            ->with('unmatched_nis_list', $unmatchedFiles)
            ->with('invalid_file_types', $invalidTypeFiles);
    }

    /**
     * Checks whether raw binary bytes represent a valid image (JPEG, PNG, WEBP, GIF).
     */
    private function isValidImageBinary(string $bytes): bool
    {
        if (strlen($bytes) < 4) {
            return false;
        }

        // Check standard magic bytes: JPEG (\xFF\xD8\xFF), PNG (\x89PNG), GIF (GIF8), WEBP (RIFF....WEBP)
        if (
            str_starts_with($bytes, "\xFF\xD8\xFF") ||
            str_starts_with($bytes, "\x89PNG") ||
            str_starts_with($bytes, 'GIF8') ||
            (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP')
        ) {
            return true;
        }

        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($bytes);
            if ($img !== false) {
                imagedestroy($img);

                return true;
            }
        }

        return false;
    }

    /**
     * Compresses and resizes a pasfoto binary to max 450x600px (3x4 ratio) at 80% JPEG quality using PHP GD.
     *
     * @return array{0: string, 1: string}
     */
    private function compressPasfotoBinary(string $rawBinary, string $originalExt): array
    {
        if (! function_exists('imagecreatefromstring') || strlen($rawBinary) < 120) {
            return [$rawBinary, $originalExt];
        }

        $srcImg = @imagecreatefromstring($rawBinary);
        if (! $srcImg) {
            return [$rawBinary, $originalExt];
        }

        $srcW = imagesx($srcImg);
        $srcH = imagesy($srcImg);

        if ($srcW <= 4 || $srcH <= 4) {
            imagedestroy($srcImg);

            return [$rawBinary, $originalExt];
        }

        $maxW = 450;
        $maxH = 600;
        $targetW = $srcW;
        $targetH = $srcH;

        if ($srcW > $maxW || $srcH > $maxH) {
            $ratio = min($maxW / $srcW, $maxH / $srcH);
            $targetW = max(1, (int) round($srcW * $ratio));
            $targetH = max(1, (int) round($srcH * $ratio));
        }

        $dstImg = imagecreatetruecolor($targetW, $targetH);
        if (! $dstImg) {
            imagedestroy($srcImg);

            return [$rawBinary, $originalExt];
        }

        // Fill white background for transparent PNG/WebP
        $white = imagecolorallocate($dstImg, 255, 255, 255);
        imagefilledrectangle($dstImg, 0, 0, $targetW, $targetH, $white);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        ob_start();
        imagejpeg($dstImg, null, 80);
        $compressedBinary = ob_get_clean();

        imagedestroy($srcImg);
        imagedestroy($dstImg);

        if ($compressedBinary && strlen($compressedBinary) > 0 && (strlen($compressedBinary) < strlen($rawBinary) || $srcW > $maxW || $srcH > $maxH)) {
            return [$compressedBinary, 'jpg'];
        }

        return [$rawBinary, $originalExt];
    }
}

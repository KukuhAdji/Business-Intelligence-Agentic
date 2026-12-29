<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetSalesParser
{
    private const MAX_ROWS = 10000;

    private const MAX_XML_BYTES = 20_971_520; // 20 MB guard against zip bombs

    /**
     * Built-in Excel date/time number format IDs.
     *
     * @var array<int, int>
     */
    private const BUILTIN_DATE_NUM_FMTS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /**
     * Parse an uploaded .csv, .txt, or .xlsx file into normalized associative rows.
     *
     * @return array{format: 'csv'|'xlsx', headers: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>}
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if (! is_string($path) || ! is_file($path)) {
            throw ValidationException::withMessages([
                'sales_file' => 'Berkas unggahan tidak dapat dibaca.',
            ]);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $magic = (string) file_get_contents($path, false, null, 0, 4);
        $isXlsx = $ext === 'xlsx' || $magic === "PK\x03\x04";

        if ($isXlsx) {
            return $this->parseXlsx($path);
        }

        return $this->parseCsv($path);
    }

    /**
     * Generate a clean UTF-8 CSV template string.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    public function buildCsvTemplate(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }

        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /**
     * Generate a valid Office Open XML (.xlsx) binary template readable by Excel, LibreOffice, and this parser.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    public function buildXlsxTemplate(array $headers, array $rows, string $sheetTitle = 'Rekap Penjualan'): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'brise_xlsx_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);
            throw new \RuntimeException('Gagal menginisialisasi arsip XLSX.');
        }

        $allRows = array_merge([$headers], $rows);
        $sheetXml = $this->buildWorksheetXml($allRows);
        $safeTitle = htmlspecialchars(mb_substr($sheetTitle, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$safeTitle.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'</styleSheet>');

        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $binary;
    }

    /**
     * @return array{format: 'csv', headers: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>}
     */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'sales_file' => 'Berkas CSV tidak dapat dibuka.',
            ]);
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            throw ValidationException::withMessages([
                'sales_file' => 'Berkas CSV kosong atau header tidak ditemukan.',
            ]);
        }

        // Auto-detect comma vs semicolon delimiter (common in Indonesian Excel CSV exports).
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $rawHeader = fgetcsv($handle, 0, $delimiter);
        if (! is_array($rawHeader) || $rawHeader === []) {
            fclose($handle);
            throw ValidationException::withMessages([
                'sales_file' => 'Header kolom CSV tidak ditemukan.',
            ]);
        }

        $headers = array_map(fn ($col): string => $this->normalizeHeader((string) $col), $rawHeader);
        $rows = [];
        $lineNumber = 1;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $lineNumber++;
            if (count(array_filter($row, fn ($v): bool => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }

            $assoc = [];
            foreach ($headers as $idx => $colName) {
                if ($colName === '') {
                    continue;
                }
                $assoc[$colName] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
            }

            $rows[] = ['line' => $lineNumber, 'values' => $assoc];
        }

        fclose($handle);

        return [
            'format' => 'csv',
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{format: 'xlsx', headers: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>}
     */
    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'sales_file' => 'Berkas Excel (.xlsx) rusak atau tidak dapat dibaca.',
            ]);
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $dateStyleIndices = $this->readDateStyleIndices($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXml = $this->readZipEntrySafe($zip, $sheetPath);

            if ($sheetXml === null) {
                throw ValidationException::withMessages([
                    'sales_file' => 'Sheet data pada berkas Excel (.xlsx) tidak ditemukan.',
                ]);
            }

            $xml = $this->loadXmlSafe($sheetXml);
            if (! $xml) {
                throw ValidationException::withMessages([
                    'sales_file' => 'Struktur XML berkas Excel (.xlsx) tidak valid.',
                ]);
            }

            $ns = $xml->getNamespaces(true);
            $mainNs = $ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $sheetData = $xml->children($mainNs)->sheetData ?? $xml->sheetData;

            if (! $sheetData) {
                throw ValidationException::withMessages([
                    'sales_file' => 'Berkas Excel (.xlsx) tidak memiliki data tabel.',
                ]);
            }

            $rawRows = [];
            foreach ($sheetData->children($mainNs)->row as $rowNode) {
                $rowAttr = $rowNode->attributes();
                $excelRowNum = isset($rowAttr['r']) ? (int) $rowAttr['r'] : (count($rawRows) + 1);
                $cells = [];

                foreach ($rowNode->children($mainNs)->c as $cellNode) {
                    $cAttr = $cellNode->attributes();
                    $ref = (string) ($cAttr['r'] ?? '');
                    $colIndex = $ref !== '' ? $this->columnLettersToIndex($ref) : count($cells);
                    $cellType = (string) ($cAttr['t'] ?? '');
                    $styleIdx = isset($cAttr['s']) ? (int) $cAttr['s'] : -1;

                    $cells[$colIndex] = $this->extractCellValue($cellNode, $mainNs, $cellType, $styleIdx, $sharedStrings, $dateStyleIndices);
                }

                if ($cells === []) {
                    continue;
                }

                ksort($cells);
                $maxCol = (int) array_key_last($cells);
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[$i] = trim((string) ($cells[$i] ?? ''));
                }

                if (count(array_filter($dense, fn (string $v): bool => $v !== '')) === 0) {
                    continue;
                }

                $rawRows[] = ['line' => $excelRowNum, 'cells' => $dense];
                if (count($rawRows) > self::MAX_ROWS + 1) {
                    break;
                }
            }

            if ($rawRows === []) {
                throw ValidationException::withMessages([
                    'sales_file' => 'Berkas Excel (.xlsx) kosong atau tidak memiliki baris data.',
                ]);
            }

            $headerRow = array_shift($rawRows);
            $headers = array_map(fn (string $col): string => $this->normalizeHeader($col), $headerRow['cells']);

            $rows = [];
            foreach ($rawRows as $r) {
                $assoc = [];
                foreach ($headers as $idx => $colName) {
                    if ($colName === '') {
                        continue;
                    }
                    $assoc[$colName] = $r['cells'][$idx] ?? '';
                }
                $rows[] = ['line' => $r['line'], 'values' => $assoc];
            }

            return [
                'format' => 'xlsx',
                'headers' => $headers,
                'rows' => $rows,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $content = $this->readZipEntrySafe($zip, 'xl/sharedStrings.xml');
        if ($content === null) {
            return [];
        }

        $xml = $this->loadXmlSafe($content);
        if (! $xml) {
            return [];
        }

        $ns = $xml->getNamespaces(true);
        $mainNs = $ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $strings = [];

        foreach ($xml->children($mainNs)->si as $si) {
            $siChildren = $si->children($mainNs);
            if (isset($siChildren->t)) {
                $strings[] = (string) $siChildren->t;
            } elseif (isset($siChildren->r)) {
                $buf = '';
                foreach ($siChildren->r as $run) {
                    $buf .= (string) ($run->children($mainNs)->t ?? '');
                }
                $strings[] = $buf;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * Detect style indices (cellXfs index) formatted as dates or datetimes in xl/styles.xml.
     *
     * @return array<int, bool>
     */
    private function readDateStyleIndices(ZipArchive $zip): array
    {
        $content = $this->readZipEntrySafe($zip, 'xl/styles.xml');
        if ($content === null) {
            return [];
        }

        $xml = $this->loadXmlSafe($content);
        if (! $xml) {
            return [];
        }

        $ns = $xml->getNamespaces(true);
        $mainNs = $ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $root = $xml->children($mainNs);

        $customDateFmts = [];
        if (isset($root->numFmts)) {
            foreach ($root->numFmts->children($mainNs)->numFmt as $nf) {
                $attrs = $nf->attributes();
                $fmtId = (int) ($attrs['numFmtId'] ?? 0);
                $code = strtolower((string) ($attrs['formatCode'] ?? ''));
                // Strip quoted text and bracketed color/locale tokens before checking for date symbols.
                $stripped = (string) preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code);
                if (preg_match('/[ymd]/', $stripped) === 1 && ! str_contains($stripped, '#')) {
                    $customDateFmts[$fmtId] = true;
                }
            }
        }

        $dateStyleIndices = [];
        if (isset($root->cellXfs)) {
            $idx = 0;
            foreach ($root->cellXfs->children($mainNs)->xf as $xf) {
                $attrs = $xf->attributes();
                $numFmtId = (int) ($attrs['numFmtId'] ?? 0);
                if (in_array($numFmtId, self::BUILTIN_DATE_NUM_FMTS, true) || isset($customDateFmts[$numFmtId])) {
                    $dateStyleIndices[$idx] = true;
                }
                $idx++;
            }
        }

        return $dateStyleIndices;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $wbXml = $this->readZipEntrySafe($zip, 'xl/workbook.xml');
        $relsXml = $this->readZipEntrySafe($zip, 'xl/_rels/workbook.xml.rels');

        if ($wbXml !== null && $relsXml !== null) {
            $wb = $this->loadXmlSafe($wbXml);
            $rels = $this->loadXmlSafe($relsXml);
            if ($wb && $rels) {
                $ns = $wb->getNamespaces(true);
                $mainNs = $ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
                $rNs = $ns['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
                $sheets = $wb->children($mainNs)->sheets?->children($mainNs)->sheet;
                if ($sheets && isset($sheets[0])) {
                    $rId = (string) ($sheets[0]->attributes($rNs)['id'] ?? '');
                    if ($rId !== '') {
                        foreach ($rels->children() as $rel) {
                            $rAttr = $rel->attributes();
                            if ((string) ($rAttr['Id'] ?? '') === $rId) {
                                $target = ltrim((string) ($rAttr['Target'] ?? ''), '/');
                                if ($target !== '') {
                                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                                }
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @param  array<int, bool>  $dateStyleIndices
     */
    private function extractCellValue(
        SimpleXMLElement $cellNode,
        string $mainNs,
        string $cellType,
        int $styleIdx,
        array $sharedStrings,
        array $dateStyleIndices,
    ): string {
        $children = $cellNode->children($mainNs);

        if ($cellType === 'inlineStr') {
            if (isset($children->is)) {
                $isChildren = $children->is->children($mainNs);
                if (isset($isChildren->t)) {
                    return (string) $isChildren->t;
                }
                if (isset($isChildren->r)) {
                    $buf = '';
                    foreach ($isChildren->r as $run) {
                        $buf .= (string) ($run->children($mainNs)->t ?? '');
                    }

                    return $buf;
                }
            }

            return '';
        }

        $raw = isset($children->v) ? (string) $children->v : '';
        if ($raw === '') {
            return '';
        }

        if ($cellType === 's') {
            return $sharedStrings[(int) $raw] ?? '';
        }

        if ($cellType === 'b') {
            return $raw === '1' ? 'true' : 'false';
        }

        if ($cellType === 'str' || $cellType === 'e') {
            return $raw;
        }

        // Numeric cell: convert Excel serial date if style indicates a date/time format.
        if (isset($dateStyleIndices[$styleIdx]) && is_numeric($raw)) {
            $serial = (float) $raw;
            if ($serial >= 25000 && $serial <= 90000) {
                return $this->excelSerialToDateTimeString($serial);
            }
        }

        return $raw;
    }

    public function excelSerialToDateTimeString(float $serial): string
    {
        $days = (int) floor($serial);
        $secondsOfDay = (int) round(($serial - $days) * 86400);

        return Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')
            ->addDays($days)
            ->addSeconds($secondsOfDay)
            ->format('Y-m-d H:i:s');
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?? '';
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(ord('A') + $mod).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    /**
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    private function buildWorksheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $styleAttr = $rIdx === 0 ? ' s="1"' : '';
            $xml .= '<row r="'.$rowNum.'">';

            foreach (array_values($row) as $cIdx => $val) {
                $cellRef = $this->indexToColumnLetters($cIdx).$rowNum;
                if ($rIdx > 0 && (is_int($val) || is_float($val))) {
                    $xml .= '<c r="'.$cellRef.'"'.$styleAttr.'><v>'.$val.'</v></c>';
                } else {
                    $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$cellRef.'" t="inlineStr"'.$styleAttr.'><is><t>'.$escaped.'</t></is></c>';
                }
            }

            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function normalizeHeader(string $raw): string
    {
        $clean = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $clean = strtolower(trim($clean));

        return (string) preg_replace('/[\s\-]+/', '_', $clean);
    }

    private function readZipEntrySafe(ZipArchive $zip, string $entryName): ?string
    {
        $stat = $zip->statName($entryName);
        if (! is_array($stat)) {
            return null;
        }
        if (($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
            throw ValidationException::withMessages([
                'sales_file' => 'Ukuran isi berkas Excel melebihi batas aman 20 MB.',
            ]);
        }

        $data = $zip->getFromName($entryName);

        return is_string($data) ? $data : null;
    }

    private function loadXmlSafe(string $xmlString): ?SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlString, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $xml instanceof SimpleXMLElement ? $xml : null;
    }
}

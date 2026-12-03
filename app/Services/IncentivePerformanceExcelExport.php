<?php

namespace App\Services;

use App\Models\IncentiveTier;
use Illuminate\Support\Collection;

class IncentivePerformanceExcelExport
{
    public function render(Collection $performanceRows, string $period): string
    {
        $rows = [[
            'Periode', 'Nama pegawai', 'Email', 'Role', 'Cabang', 'Mata uang',
            'Tipe promotor', 'Transaksi eligible', 'Total pengajuan', 'Menunggu approval',
            'Approved belum lunas', 'Ditolak', 'Omzet eligible', 'Modal eligible',
            'Keuntungan / capaian', 'Status target', 'Tier aktif', 'Target tier aktif',
            'Target berikutnya', 'Tarif (%)', 'Insentif', 'Progress (%)', 'Status audit',
        ]];

        foreach ($performanceRows as $row) {
            $rows[] = [
                $period,
                $row['user']->name,
                $row['user']->email,
                $row['user']->role->label(),
                $row['branch']?->name,
                $row['currency'],
                IncentiveTier::TYPES[$row['type']] ?? $row['type'],
                $row['eligible_transactions'],
                $row['total_transactions'],
                $row['pending_approval'],
                $row['approved_unpaid'],
                $row['rejected'],
                $row['sales'],
                $row['capital'],
                $row['profit'],
                match ($row['target_status']) {
                    'reached' => 'Target tercapai',
                    'not_reached' => 'Belum mencapai target',
                    default => 'Target belum diatur',
                },
                $row['tier_label'],
                $row['tier_target'],
                $row['next_target'],
                $row['reward_value'],
                $row['incentive'],
                round((float) $row['progress_percent'], 2),
                $row['issues']->isEmpty() ? 'Normal' : $row['issues']->join('; '),
            ];
        }

        return $this->zip([
            '[Content_Types].xml' => $this->contentTypes(),
            '_rels/.rels' => $this->rootRelationships(),
            'xl/workbook.xml' => $this->workbook(),
            'xl/_rels/workbook.xml.rels' => $this->workbookRelationships(),
            'xl/styles.xml' => $this->styles(),
            'xl/worksheets/sheet1.xml' => $this->worksheet($rows),
        ]);
    }

    private function worksheet(array $rows): string
    {
        $numericColumns = range(7, 21);
        $moneyColumns = [12, 13, 14, 17, 18, 20];
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $xml .= '<cols><col min="1" max="1" width="13" customWidth="1"/><col min="2" max="4" width="22" customWidth="1"/><col min="5" max="7" width="20" customWidth="1"/><col min="8" max="22" width="19" customWidth="1"/><col min="23" max="23" width="42" customWidth="1"/></cols><sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $xml .= '<row r="'.$excelRow.'">';
            foreach ($row as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex + 1).$excelRow;
                $numeric = $rowIndex > 0 && in_array($columnIndex, $numericColumns, true) && $value !== null && $value !== '';
                $style = $rowIndex === 0 ? 1 : (in_array($columnIndex, $moneyColumns, true) ? 2 : 0);
                if ($numeric) {
                    $xml .= '<c r="'.$reference.'" s="'.$style.'" t="n"><v>'.(float) $value.'</v></c>';
                } else {
                    $xml .= '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$this->escape($value).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData><autoFilter ref="A1:W1"/></worksheet>';
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    }

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Audit Insentif" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF047857"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>';
    }

    /** Build a standards-compliant ZIP archive in memory without requiring ext-zip. */
    private function zip(array $files): string
    {
        $body = '';
        $directory = '';
        $offset = 0;
        [$dosTime, $dosDate] = $this->dosTimestamp();

        foreach ($files as $name => $contents) {
            $compressed = gzdeflate($contents, 6);
            $crc = crc32($contents);
            $nameLength = strlen($name);
            $compressedLength = strlen($compressed);
            $length = strlen($contents);
            $local = pack('VvvvvvVVVvv', 0x04034B50, 20, 0, 8, $dosTime, $dosDate, $crc, $compressedLength, $length, $nameLength, 0).$name.$compressed;
            $body .= $local;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0, 8, $dosTime, $dosDate, $crc, $compressedLength, $length, $nameLength, 0, 0, 0, 0, 0, $offset).$name;
            $offset += strlen($local);
        }

        $count = count($files);

        return $body.$directory.pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, strlen($directory), strlen($body), 0);
    }

    private function dosTimestamp(): array
    {
        $now = getdate();

        return [(($now['hours'] & 0x1F) << 11) | (($now['minutes'] & 0x3F) << 5) | (($now['seconds'] >> 1) & 0x1F), ((max(1980, $now['year']) - 1980) << 9) | (($now['mon'] & 0xF) << 5) | ($now['mday'] & 0x1F)];
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    private function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

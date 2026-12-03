<?php

namespace App\Export;

/**
 * Writes a small .xlsx workbook (several sheets, bold header rows, frozen header, filters, column widths)
 * with PHP's zip and XML extensions only. Text is written as inline strings, so cell content is never
 * read as a formula by spreadsheet apps.
 */
final class XlsxWriter
{
    /** @var list<array{title: string, rows: list<list<scalar|null>>, widths: list<int>, bold: list<int>, table: bool}> */
    private array $sheets = [];

    /**
     * @param list<list<scalar|null>> $rows
     * @param list<int>               $widths    column widths in characters
     * @param list<int>               $boldRows  0-based rows to print bold
     * @param bool                    $table     true: row 0 is a header that is frozen and gets filters
     */
    public function addSheet(string $title, array $rows, array $widths = [], array $boldRows = [0], bool $table = true): void
    {
        $title = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $title));
        $this->sheets[] = [
            'title' => mb_substr($title === '' ? 'Sheet'.(\count($this->sheets) + 1) : $title, 0, 31),
            'rows' => $rows,
            'widths' => $widths,
            'bold' => $boldRows,
            'table' => $table,
        ];
    }

    /** Writes the workbook to $path. */
    public function save(string $path): void
    {
        if ($this->sheets === []) {
            throw new \LogicException('A workbook needs at least one sheet.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create the spreadsheet file.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString(sprintf('xl/worksheets/sheet%d.xml', $i + 1), $this->worksheet($sheet));
        }

        if (!$zip->close()) {
            throw new \RuntimeException('Cannot write the spreadsheet file.');
        }
    }

    private function contentTypes(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach (array_keys($this->sheets) as $i) {
            $xml .= sprintf('<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', $i + 1);
        }

        return $xml.'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        $names = '';
        foreach ($this->sheets as $i => $sheet) {
            $sheets .= sprintf('<sheet name="%s" sheetId="%d" r:id="rId%d"/>', self::esc($sheet['title']), $i + 1, $i + 1);
            if ($sheet['table'] && $sheet['rows'] !== []) {
                $names .= sprintf(
                    '<definedName name="_xlnm._FilterDatabase" localSheetId="%d" hidden="1">%s</definedName>',
                    $i,
                    self::esc("'".str_replace("'", "''", $sheet['title'])."'!".$this->absoluteRange($sheet['rows'])),
                );
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets>'
            .($names !== '' ? '<definedNames>'.$names.'</definedNames>' : '')
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $count = \count($this->sheets);
        for ($i = 1; $i <= $count; ++$i) {
            $xml .= sprintf('<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>', $i, $i);
        }
        $xml .= sprintf('<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>', $count + 1);

        return $xml.'</Relationships>';
    }

    /** Style 0: normal, 1: bold header with grey fill and border, 2: normal with wrapped text. */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FF94A3B8"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /** @param array{title: string, rows: list<list<scalar|null>>, widths: list<int>, bold: list<int>, table: bool} $sheet */
    private function worksheet(array $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        $xml .= '<sheetViews><sheetView workbookViewId="0">'
            .($sheet['table'] ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '')
            .'</sheetView></sheetViews>';

        if ($sheet['widths'] !== []) {
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $i => $width) {
                $xml .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, $width);
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach ($sheet['rows'] as $r => $row) {
            $bold = \in_array($r, $sheet['bold'], true);
            $xml .= sprintf('<row r="%d">', $r + 1);
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $ref = self::column($c).($r + 1);
                $style = $bold ? 1 : 2;
                if (\is_int($value) || \is_float($value)) {
                    $xml .= sprintf('<c r="%s" s="%d"><v>%s</v></c>', $ref, $style, $value);
                } else {
                    if (\is_bool($value)) {
                        $value = $value ? 'Yes' : 'No';
                    }
                    $xml .= sprintf('<c r="%s" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>', $ref, $style, self::esc((string) $value));
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($sheet['table'] && $sheet['rows'] !== []) {
            $xml .= sprintf('<autoFilter ref="%s"/>', $this->range($sheet['rows']));
        }

        return $xml.'</worksheet>';
    }

    /** @param list<list<scalar|null>> $rows */
    private function range(array $rows): string
    {
        return 'A1:'.self::column(max(0, \count($rows[0]) - 1)).\count($rows);
    }

    /** @param list<list<scalar|null>> $rows */
    private function absoluteRange(array $rows): string
    {
        return '$A$1:$'.self::column(max(0, \count($rows[0]) - 1)).'$'.\count($rows);
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    private static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = \chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** Escapes text for XML and drops control characters XML does not allow. */
    private static function esc(string $value): string
    {
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';

        return htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}

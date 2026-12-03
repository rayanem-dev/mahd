<?php
declare(strict_types=1);
/* Écrivain Excel (.xlsx) minimal, sans dépendance (ZipArchive). Mise en forme soignée : titre, en-têtes colorés, lignes alternées, bordures fines,
   formats monétaires / dates / pourcentages, ligne de total, volets figés, filtre automatique, largeur des colonnes, impression A4 ajustée, sens RTL.
   Toutes les chaînes sont écrites en texte (jamais en formule) : aucun risque d'injection de formule, contrairement au CSV. */

final class XlsxBook
{
    /** @var XlsxSheet[] */
    public array $sheets = [];
    private array $fonts = [], $fills = [], $borders = [], $xfs = [], $numFmts = [];

    public function __construct()
    {
        $this->font([]); $this->fills[] = '<fill><patternFill patternType="none"/></fill>'; $this->fills[] = '<fill><patternFill patternType="gray125"/></fill>';
        $this->borders[] = '<border><left/><right/><top/><bottom/><diagonal/></border>';
        $this->xf([]);   // style 0 = défaut
    }
    public function sheet(string $name, array $opt = []): XlsxSheet { return $this->sheets[] = new XlsxSheet($this, $name, $opt); }

    private function font(array $f): int
    {
        $x = '<font>' . (!empty($f['b']) ? '<b/>' : '') . (!empty($f['i']) ? '<i/>' : '') . '<sz val="' . ($f['sz'] ?? 11) . '"/><color rgb="FF' . ($f['color'] ?? '000000') . '"/><name val="Calibri"/><family val="2"/></font>';
        $i = array_search($x, $this->fonts, true); if ($i === false) { $this->fonts[] = $x; $i = count($this->fonts) - 1; } return $i;
    }
    private function fill(?string $rgb): int
    {
        if (!$rgb) return 0;
        $x = '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $rgb . '"/><bgColor indexed="64"/></patternFill></fill>';
        $i = array_search($x, $this->fills, true); if ($i === false) { $this->fills[] = $x; $i = count($this->fills) - 1; } return $i;
    }
    private function border(?string $kind): int
    {
        if (!$kind) return 0;
        $c = '<color rgb="FFC9D3E0"/>'; $t = $kind === 'total' ? '<top style="medium"><color rgb="FF3F6FA3"/></top>' : '<top style="thin">' . $c . '</top>';
        $x = '<border><left style="thin">' . $c . '</left><right style="thin">' . $c . '</right>' . $t . '<bottom style="thin">' . $c . '</bottom><diagonal/></border>';
        $i = array_search($x, $this->borders, true); if ($i === false) { $this->borders[] = $x; $i = count($this->borders) - 1; } return $i;
    }
    private function numFmt(?string $code): int
    {
        $builtin = ['0' => 1, '#,##0' => 3, '0%' => 9];
        if ($code === null || $code === '') return 0;
        if (isset($builtin[$code])) return $builtin[$code];
        $i = array_search($code, $this->numFmts, true); if ($i === false) { $i = 164 + count($this->numFmts); $this->numFmts[$i] = $code; } return (int)$i;
    }
    /** Enregistre (une seule fois) une combinaison de style et renvoie son indice. */
    public function xf(array $s): int
    {
        $k = json_encode($s); if (isset($this->xfs[$k])) return $this->xfs[$k][0];
        $font = $this->font($s['font'] ?? []); $fill = $this->fill($s['fill'] ?? null); $border = $this->border($s['border'] ?? null); $nf = $this->numFmt($s['fmt'] ?? null);
        $al = '';
        if (isset($s['h']) || isset($s['wrap']) || isset($s['v'])) $al = '<alignment' . (isset($s['h']) ? ' horizontal="' . $s['h'] . '"' : '') . ' vertical="' . ($s['v'] ?? 'center') . '"' . (!empty($s['wrap']) ? ' wrapText="1"' : '') . '/>';
        $x = '<xf numFmtId="' . $nf . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"' . ($nf ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '') . ($al ? ' applyAlignment="1">' . $al . '</xf>' : '/>');
        $idx = count($this->xfs); $this->xfs[$k] = [$idx, $x]; return $idx;
    }
    private function stylesXml(): string
    {
        $nf = ''; foreach ($this->numFmts as $id => $code) $nf .= '<numFmt numFmtId="' . $id . '" formatCode="' . XlsxSheet::x($code) . '"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($nf ? '<numFmts count="' . count($this->numFmts) . '">' . $nf . '</numFmts>' : '')
            . '<fonts count="' . count($this->fonts) . '">' . implode('', $this->fonts) . '</fonts><fills count="' . count($this->fills) . '">' . implode('', $this->fills) . '</fills>'
            . '<borders count="' . count($this->borders) . '">' . implode('', $this->borders) . '</borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($this->xfs) . '">' . implode('', array_map(fn($a) => $a[1], $this->xfs)) . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
    /** Écrit le classeur dans $path. */
    public function save(string $path): void
    {
        $z = new ZipArchive();
        if ($z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('xlsx_zip');
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets>';
        $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $names = '';
        foreach ($this->sheets as $i => $s) {
            $n = $i + 1;
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="' . XlsxSheet::x($s->name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $z->addFromString('xl/worksheets/sheet' . $n . '.xml', $s->xml());
            if ($s->headerRow) $names .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">\'' . str_replace("'", "''", XlsxSheet::x($s->name)) . '\'!$' . $s->headerRow . ':$' . $s->headerRow . '</definedName>';
        }
        $rel .= '<Relationship Id="rId' . (count($this->sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $wb .= '</sheets>' . ($names ? '<definedNames>' . $names . '</definedNames>' : '') . '<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>';
        $z->addFromString('[Content_Types].xml', $ct . '</Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', $wb); $z->addFromString('xl/_rels/workbook.xml.rels', $rel); $z->addFromString('xl/styles.xml', $this->stylesXml());
        $z->close();
    }
    /** Envoie le fichier au navigateur et arrête le script. */
    public function download(string $filename): never
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mahdx'); $this->save($tmp);
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . filesize($tmp)); header('Cache-Control: no-store');
        readfile($tmp); @unlink($tmp); exit;
    }
}

final class XlsxSheet
{
    public int $headerRow = 0;
    private array $rows = [], $widths = [], $merges = [], $bars = [];
    private int $r = 0, $cols = 0, $zebra = 0, $firstData = 0, $lastData = 0;
    private bool $rtl, $landscape;
    private string $footer;
    public function __construct(private XlsxBook $book, public string $name, array $opt = [])
    {
        $this->name = mb_substr(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name), 0, 31) ?: 'Feuille';
        $this->rtl = !empty($opt['rtl']); $this->landscape = !empty($opt['landscape']); $this->footer = (string)($opt['footer'] ?? 'Mahd');
    }
    public static function x(string $s): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
    public static function col(int $i): string { $s = ''; for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s; return $s; }

    private const BRAND = '3F6FA3', LIGHT = 'EEF3F9', TOTAL = 'DCE6F2';
    private function styleFor(string $type, bool $zebra, array $extra = []): int
    {
        $s = ['border' => 'thin', 'v' => 'center'];
        switch ($type) {
            case 'm': $s['fmt'] = '#,##0'; $s['h'] = 'right'; break;
            case 'i': $s['fmt'] = '0'; $s['h'] = 'center'; break;
            case 'h': $s['fmt'] = '0.0'; $s['h'] = 'center'; break;
            case 'p': $s['fmt'] = '0%'; $s['h'] = 'center'; break;
            case 'd': $s['fmt'] = 'dd/mm/yyyy'; $s['h'] = 'center'; break;
            case 'c': $s['h'] = 'center'; break;
            case 'w': $s['wrap'] = true; break;
        }
        if ($zebra) $s['fill'] = self::LIGHT;
        return $this->book->xf($s + $extra);
    }
    private function put(array $cells): void { $this->rows[++$this->r] = $cells; $this->cols = max($this->cols, count($cells)); }

    public function title(string $text, int $span = 6): static
    {
        $this->put([[$text, $this->book->xf(['font' => ['b' => 1, 'sz' => 16, 'color' => self::BRAND], 'v' => 'center'])]]);
        $this->merges[] = 'A' . $this->r . ':' . self::col($span - 1) . $this->r; $this->cols = max($this->cols, $span); return $this;
    }
    public function subtitle(string $text, int $span = 6): static
    {
        $this->put([[$text, $this->book->xf(['font' => ['i' => 1, 'sz' => 10, 'color' => '5A6B7F'], 'v' => 'center'])]]);
        $this->merges[] = 'A' . $this->r . ':' . self::col($span - 1) . $this->r; $this->cols = max($this->cols, $span); return $this;
    }
    public function blank(): static { $this->r++; return $this; }
    /** Ligne de légende : étiquette en gras + valeur (ex. « Période » : 2026-12). */
    public function info(string $label, string $value): static
    {
        $this->put([[$label, $this->book->xf(['font' => ['b' => 1], 'v' => 'center'])], [$value, $this->book->xf(['v' => 'center', 'h' => 'left'])]]); return $this;
    }
    public function header(array $labels, array $widths = []): static
    {
        $st = $this->book->xf(['font' => ['b' => 1, 'color' => 'FFFFFF'], 'fill' => self::BRAND, 'border' => 'thin', 'h' => 'center', 'v' => 'center', 'wrap' => true]);
        $this->put(array_map(fn($l) => [$l, $st], $labels)); $this->headerRow = $this->r; $this->firstData = $this->r + 1; $this->zebra = 0;
        foreach ($labels as $i => $l) $this->widths[$i] = $widths[$i] ?? max(10, min(40, mb_strlen((string)$l) + 4));
        return $this;
    }
    /** $types : un code par colonne — t texte, w texte multiligne, m montant, i entier, p pourcentage (0..1), d date (AAAA-MM-JJ), c centré. */
    public function row(array $vals, array $types = [], array $opt = []): static
    {
        $z = (++$this->zebra % 2) === 0; $cells = [];
        foreach (array_values($vals) as $i => $v) {
            $t = $types[$i] ?? (is_int($v) || is_float($v) ? 'm' : 't');
            $extra = [];
            if (!empty($opt['bold'])) $extra['font'] = ['b' => 1];
            if (!empty($opt['colors'][$i])) $extra['font'] = ($extra['font'] ?? []) + ['b' => 1, 'color' => $opt['colors'][$i]];
            if (!empty($opt['fills'][$i])) $extra['fill'] = $opt['fills'][$i];
            $st = $this->styleFor($t, $z, $extra);
            if ($t === 'd' && is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) { $v = (int)floor((strtotime(substr($v, 0, 10) . ' 00:00:00 UTC') / 86400) + 25569); }
            if ($v === null || $v === '') { $cells[] = [null, $st]; continue; }
            $cells[] = [$v, $st];
            if (!is_numeric($v) || is_string($v)) $this->widths[$i] = max($this->widths[$i] ?? 8, min(50, mb_strlen((string)$v) + 3));
        }
        $this->put($cells); $this->lastData = $this->r; return $this;
    }
    public function total(array $vals, array $types = []): static
    {
        $cells = [];
        foreach (array_values($vals) as $i => $v) {
            $t = $types[$i] ?? (is_int($v) || is_float($v) ? 'm' : 't');
            $st = $this->styleFor($t, false, ['font' => ['b' => 1], 'fill' => self::TOTAL, 'border' => 'total']);
            $cells[] = [$v === '' ? null : $v, $st];
        }
        $this->put($cells); return $this;
    }
    /** Barre de données (jauge) sur la colonne $col (0 = A) pour les lignes de données déjà écrites. */
    public function dataBar(int $col): static { $this->bars[] = $col; return $this; }
    public function merge(string $range): static { $this->merges[] = $range; return $this; }
    public function width(int $col, float $w): static { $this->widths[$col] = $w; return $this; }

    public function xml(): string
    {
        $dim = 'A1:' . self::col(max(0, $this->cols - 1)) . max(1, $this->r);
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
           . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="' . $dim . '"/>'
           . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"' . ($this->rtl ? ' rightToLeft="1"' : '') . '>'
           . ($this->headerRow ? '<pane ySplit="' . $this->headerRow . '" topLeftCell="A' . ($this->headerRow + 1) . '" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/>' : '') . '</sheetView></sheetViews>'
           . '<sheetFormatPr defaultRowHeight="18"/><cols>';
        for ($i = 0; $i < $this->cols; $i++) $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($this->widths[$i] ?? 12) . '" customWidth="1"/>';
        $x .= '</cols><sheetData>';
        foreach ($this->rows as $n => $cells) {
            $h = $n === 1 ? ' ht="28" customHeight="1"' : ($n === $this->headerRow ? ' ht="30" customHeight="1"' : '');
            $x .= '<row r="' . $n . '"' . $h . '>';
            foreach ($cells as $i => [$v, $st]) {
                $ref = self::col($i) . $n;
                if ($v === null) $x .= '<c r="' . $ref . '" s="' . $st . '"/>';
                elseif (is_int($v) || is_float($v) || (is_string($v) && false)) $x .= '<c r="' . $ref . '" s="' . $st . '"><v>' . (is_float($v) ? rtrim(rtrim(sprintf('%.6F', $v), '0'), '.') : $v) . '</v></c>';
                else $x .= '<c r="' . $ref . '" s="' . $st . '" t="inlineStr"><is><t xml:space="preserve">' . self::x((string)$v) . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if ($this->headerRow && $this->lastData >= $this->firstData) $x .= '<autoFilter ref="A' . $this->headerRow . ':' . self::col($this->cols - 1) . $this->lastData . '"/>';
        if ($this->merges) $x .= '<mergeCells count="' . count($this->merges) . '">' . implode('', array_map(fn($m) => '<mergeCell ref="' . $m . '"/>', $this->merges)) . '</mergeCells>';
        foreach ($this->bars as $k => $c) if ($this->lastData >= $this->firstData) {
            $L = self::col($c); $x .= '<conditionalFormatting sqref="' . $L . $this->firstData . ':' . $L . $this->lastData . '"><cfRule type="dataBar" priority="' . ($k + 1) . '"><dataBar><cfvo type="num" val="0"/><cfvo type="num" val="1"/><color rgb="FF5FB88F"/></dataBar></cfRule></conditionalFormatting>';
        }
        $x .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.7" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="' . ($this->landscape ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;L' . self::x($this->footer) . '&amp;C' . '&amp;D' . '&amp;R&amp;P / &amp;N</oddFooter></headerFooter></worksheet>';
        return $x;
    }
}

<?php

namespace App\Modules\Reports;

require_once __DIR__ . '/../../../libs/fpdf.php';

/**
 * Downloadable PDF version of the public report, drawn in the app's own
 * design: Bricolage Grotesque headings, Inter body, teal accent, quiet
 * hairlines and rounded cards.
 *
 * FPDF core fonts are cp1252, so every piece of user text goes through t().
 */
class ReportPdf extends \FPDF
{
    // Palette (mirrors tw-config.js / app.css)
    private const INK = '#18181B';
    private const G700 = '#3F3F46';
    private const G600 = '#52525B';
    private const G500 = '#71717A';
    private const G400 = '#A1A1AA';
    private const G300 = '#D4D4D8';
    private const G200 = '#E4E4E7';
    private const G100 = '#F4F4F5';
    private const ACCENT = '#134e4a';
    private const ACCENT_2 = '#2E6B5C';
    private const ACCENT_50 = '#f2fbf8';
    private const ACCENT_100 = '#dcf3ec';

    private const TONES = [
        'PASS'    => ['#15803d', '#f0fdf4', 'Pass'],
        'WARNING' => ['#b45309', '#fffbeb', 'Warn'],
        'FAIL'    => ['#b91c1c', '#fef2f2', 'Fail'],
        'ERROR'   => ['#b91c1c', '#fef2f2', 'Error'],
    ];

    /** Page columns in the detailed table: [data key prefix, header label] */
    private const CHECKS = [
        ['h1', 'H1'], ['meta', 'Meta'], ['noindex', 'Indexing'], ['faq', 'FAQ'],
        ['lorem', 'Placeholder'], ['staging', 'Staging'], ['word', 'Keywords'],
    ];

    private const MARGIN = 16;
    private const MAX_ROWS = 1000;

    private array $data;
    private array $report;
    private string $reportUrl;
    private float $contentW;

    public function __construct(array $data, array $report, string $reportUrl)
    {
        parent::__construct('P', 'mm', 'A4');
        $this->data = $data;
        $this->report = $report;
        $this->reportUrl = $reportUrl;
        $this->contentW = $this->GetPageWidth() - 2 * self::MARGIN;

        $this->AddFont('inter', '', 'inter.json');
        $this->AddFont('inter', 'B', 'interb.json');
        $this->AddFont('interm', '', 'interm.json');
        $this->AddFont('bricolage', 'B', 'bricolageb.json');

        $name = (string) ($data['hero']['project_name'] ?? $report['project_name'] ?? '');
        $this->SetCreator('Audit withGufran');
        $this->SetAuthor('Codezyners');
        $this->SetTitle($name . ' - SEO audit report', true);
        $this->SetSubject('SEO audit report');
        $this->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $this->SetAutoPageBreak(true, 22);
        $this->AliasNbPages();
    }

    /** Build every section and return the PDF bytes. */
    public function render(): string
    {
        $this->AddPage();
        $this->drawCover();
        $this->drawOverview();
        $this->drawSummary();
        $this->drawChecks();
        $this->drawPages();
        $this->drawClosing();
        return $this->Output('S');
    }

    // ------------------------------------------------------------------ chrome

    public function Header(): void
    {
        if ($this->PageNo() === 1) {
            return;
        }
        $hero = $this->data['hero'] ?? [];
        $this->font('interm', '', 7.5, self::G500);
        $this->SetXY(self::MARGIN, 10);
        $this->Cell($this->contentW / 2, 4, $this->t($hero['project_name'] ?? ''), 0, 0, 'L');
        $this->Cell($this->contentW / 2, 4, $this->t($this->displayDomain()), 0, 0, 'R');
        $this->hline(self::MARGIN, 16, $this->contentW, self::G200);
        $this->SetY(24);
    }

    public function Footer(): void
    {
        $y = $this->GetPageHeight() - 14;
        $this->hline(self::MARGIN, $y, $this->contentW, self::G200);
        $this->SetXY(self::MARGIN, $y + 2.5);
        $this->font('inter', '', 7, self::G400);
        $this->Cell($this->contentW / 2, 4, $this->t('Audit withGufran · SEO audit report'), 0, 0, 'L');
        $this->Cell($this->contentW / 2, 4, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
    }

    // ------------------------------------------------------------------ sections

    private function drawCover(): void
    {
        $hero = $this->data['hero'] ?? [];
        $summary = $this->data['summary'] ?? [];
        $overview = $this->data['overview'] ?? [];
        $x = self::MARGIN;
        $w = $this->contentW;

        // Brand row
        $this->circle($x + 4.5, 20.5, 4.5, self::ACCENT);
        $this->font('inter', 'B', 7.5, '#ffffff');
        $this->SetXY($x, 18.5);
        $this->Cell(9, 4, $this->t($this->initials($hero['project_name'] ?? '')), 0, 0, 'C');
        $this->SetXY($x + 12, 16.6);
        $this->font('bricolage', 'B', 10.5, self::INK);
        $this->Cell(100, 4.6, $this->fit($this->t($hero['project_name'] ?? ''), 100), 0, 2, 'L');
        $this->font('inter', '', 7.5, self::G500);
        $this->Cell(80, 3.6, 'SEO audit report', 0, 0, 'L');

        $this->font('inter', '', 7.5, self::G500);
        $this->SetXY($x + $w - 70, 16.6);
        $this->Cell(70, 4.6, 'Generated ' . date('j M Y'), 0, 2, 'R');
        $this->font('inter', 'B', 7.5, self::ACCENT);
        $this->Cell(70, 3.6, 'View the live report', 0, 0, 'R', false, $this->reportUrl);
        $this->hline($x, 30, $w, self::G200);

        // Eyebrow + title
        $this->eyebrow('SEO audit report', $x, 42);
        $name = $this->t($hero['project_name'] ?? '');
        $domain = $this->t($this->displayDomain());
        $size = $this->fitSize('bricolage', 'B', [$name, $domain], 32, 18, $w);
        $lh = $size * 0.42;
        $this->SetXY($x, 48);
        $this->font('bricolage', 'B', $size, self::INK);
        $this->Cell($w, $lh, $name, 0, 2, 'L');
        $this->SetTextColor(...$this->rgb(self::ACCENT));
        $this->Cell($w, $lh, $domain, 0, 2, 'L');

        $this->Ln(4);
        $this->font('inter', '', 10, self::G500);
        $this->MultiCell(135, 5.4, 'Every page in the sitemap checked for headings, meta tags, indexing, FAQ schema, placeholder text and staging links.', 0, 'L');

        // Figures row
        $y = $this->GetY() + 7;
        $figs = [
            [number_format((int) ($hero['total_urls'] ?? 0)), 'Pages in sitemap'],
            [number_format((int) ($hero['audited_pages'] ?? 0)), 'Pages audited'],
        ];
        if (!empty($hero['last_audit_date'])) {
            $ts = strtotime($hero['last_audit_date']);
            $figs[] = [date('j M', $ts), 'Last audit, ' . date('Y', $ts)];
        }
        $fx = $x;
        foreach ($figs as $i => [$num, $label]) {
            if ($i > 0) {
                $this->vline($fx, $y + 1, 13, self::G200);
                $fx += 7;
            }
            $this->SetXY($fx, $y);
            $this->font('bricolage', 'B', 22, self::INK);
            $this->Cell(40, 9, $num, 0, 2, 'L');
            $this->font('inter', '', 8, self::G500);
            $this->Cell(40, 4.5, $label, 0, 0, 'L');
            $this->font('bricolage', 'B', 22, self::INK);
            $fx += max($this->GetStringWidth($num), 30) + 7;
        }

        // Health score card
        $score = (int) ($summary['health_score'] ?? 0);
        $word = $score >= 80 ? 'In good shape' : ($score >= 50 ? 'Needs some work' : 'Needs attention');
        $cy = $y + 24;
        $ch = 52;
        $this->roundedRect($x, $cy, $w, $ch, 6, 'DF', self::ACCENT_50, self::ACCENT_100);

        // Ring
        $rx = $x + 26;
        $ry = $cy + $ch / 2;
        $this->ring($rx, $ry, 15, 3.2, $score / 100, self::ACCENT_100, self::ACCENT);
        $this->font('bricolage', 'B', 20, self::INK);
        $num = (string) $score;
        $nw = $this->GetStringWidth($num);
        $this->font('bricolage', 'B', 11, self::INK);
        $pw = $this->GetStringWidth('%');
        $sx = $rx - ($nw + $pw) / 2;
        $this->SetXY($sx, $ry - 4.2);
        $this->font('bricolage', 'B', 20, self::INK);
        $this->Cell($nw, 8.4, $num, 0, 0, 'L');
        $this->font('bricolage', 'B', 11, self::INK);
        $this->SetXY($sx + $nw, $ry - 1.6);
        $this->Cell($pw, 5, '%', 0, 0, 'L');

        // Text
        $tx = $x + 50;
        $this->SetXY($tx, $cy + 11);
        $this->font('inter', 'B', 7, self::ACCENT);
        $this->spaced('HEALTH SCORE', 0.35);
        $this->SetXY($tx, $cy + 16);
        $this->font('bricolage', 'B', 15, self::INK);
        $this->Cell(60, 7, $word, 0, 2, 'L');
        $this->font('inter', '', 8.5, self::G600);
        $this->SetX($tx);
        $passed = number_format((int) ($summary['total_passed'] ?? 0));
        $total = number_format((int) ($summary['total_checks'] ?? 0));
        $this->MultiCell(54, 4.6, "$passed of $total checks passed across all audited pages.", 0, 'L');

        // Counts
        $cols = [
            [$overview['passed'] ?? 0, 'Passing', '#15803d'],
            [$overview['warnings'] ?? 0, 'Warnings', '#b45309'],
            [$overview['failed'] ?? 0, 'Failing', '#b91c1c'],
        ];
        $kx = $x + 112;
        $kw = ($x + $w - 4 - $kx) / 3;
        $this->vline($kx - 4, $cy + 11, $ch - 22, self::ACCENT_100);
        foreach ($cols as $i => [$n, $label, $tone]) {
            $cx = $kx + $i * $kw;
            if ($i > 0) {
                $this->vline($cx, $cy + 17, $ch - 34, self::ACCENT_100);
            }
            $this->SetXY($cx, $cy + 17);
            $this->font('bricolage', 'B', 17, $tone);
            $this->Cell($kw, 8, number_format((int) $n), 0, 2, 'C');
            $this->font('inter', '', 7.5, self::G500);
            $this->Cell($kw, 4, $label, 0, 0, 'C');
        }

        $this->SetY($cy + $ch + 14);
    }

    private function drawOverview(): void
    {
        $o = $this->data['overview'] ?? [];
        $this->ensureSpace(48);
        $this->sectionTitle('Overview', 'Pages by ', 'result.');

        $cards = [
            [$o['total'] ?? 0, 'All pages', self::INK],
            [$o['passed'] ?? 0, 'Passing', '#15803d'],
            [$o['warnings'] ?? 0, 'Warnings', '#b45309'],
            [$o['failed'] ?? 0, 'Failing', '#b91c1c'],
            [$o['errors'] ?? 0, "Couldn't check", '#ef4444'],
            [$o['not_audited'] ?? 0, 'Not audited', self::G400],
        ];
        $gap = 3.5;
        $cw = ($this->contentW - 5 * $gap) / 6;
        $y = $this->GetY();
        foreach ($cards as $i => [$n, $label, $tone]) {
            $cx = self::MARGIN + $i * ($cw + $gap);
            $this->roundedRect($cx, $y, $cw, 21, 4, 'DF', '#ffffff', self::G200);
            $this->SetXY($cx + 4, $y + 4);
            $this->font('bricolage', 'B', 16, $tone);
            $this->Cell($cw - 8, 7, number_format((int) $n), 0, 2, 'L');
            $this->font('inter', '', 7.5, self::G500);
            $this->Cell($cw - 8, 4.5, $this->t($label), 0, 0, 'L');
        }
        $this->SetY($y + 21 + 14);
    }

    private function drawSummary(): void
    {
        $s = $this->data['summary'] ?? [];
        if (!$s) {
            return;
        }
        $lists = [
            ['Checks with most issues', '#b91c1c', '#fef2f2', 'No check has problems.',
                array_map(fn($p) => [str_replace(' Audit', '', $p['label']), (int) $p['issue_count'], '#b91c1c', null],
                    array_slice($s['top_problems'] ?? [], 0, 4))],
            ['Most common issues', '#b45309', '#fffbeb', 'No issues found.',
                array_map(fn($p) => [str_replace(' Audit', '', $p['label']), (int) $p['cnt'], null, $p['result_status']],
                    array_slice($s['common_issues'] ?? [], 0, 4))],
            ['Pages needing attention', self::ACCENT, self::ACCENT_50, 'Every page is healthy.',
                array_map(fn($p) => [preg_replace('#^https?://[^/]+#', '', $p['original_url']) ?: '/', (int) $p['fail_count'] . ' failing', '#b91c1c', null],
                    array_slice($s['pages_needing_attention'] ?? [], 0, 4))],
        ];

        $this->ensureSpace(80);
        $this->sectionTitle('Summary', 'What to fix ', 'first.');

        $gap = 4;
        $cw = ($this->contentW - 2 * $gap) / 3;
        $ch = 54;
        $y = $this->GetY();
        foreach ($lists as $i => [$title, $tone, $tint, $empty, $rows]) {
            $cx = self::MARGIN + $i * ($cw + $gap);
            $this->roundedRect($cx, $y, $cw, $ch, 5, 'DF', '#ffffff', self::G200);
            $this->circle($cx + 6.6, $y + 9.1, 1.6, $tone);
            $size = $this->fitSize('bricolage', 'B', [$title], 10.5, 8.5, $cw - 15);
            $this->SetXY($cx + 10, $y + 6.3);
            $this->font('bricolage', 'B', $size, self::INK);
            $this->Cell($cw - 13, 5.6, $title, 0, 0, 'L');

            $ry = $y + 18;
            if (!$rows) {
                $this->SetXY($cx + 5, $ry);
                $this->font('interm', '', 8.5, '#15803d');
                $this->Cell($cw - 10, 5, $empty, 0, 0, 'L');
                continue;
            }
            foreach ($rows as [$label, $value, $valueTone, $status]) {
                $this->hline($cx + 5, $ry - 1.4, $cw - 10, self::G100);
                $valueW = 18;
                $this->SetXY($cx + 5, $ry);
                $this->font('inter', '', 8.5, self::G700);
                $this->Cell($cw - 10 - $valueW, 5.6, $this->fit($this->t($label), $cw - 12 - $valueW), 0, 0, 'L');
                if ($status) {
                    $this->pill($cx + $cw - 5 - 10, $ry + 0.8, 10, (string) $value, $status);
                } else {
                    $this->font('inter', 'B', 8.5, $valueTone);
                    $this->Cell($valueW, 5.6, (string) $value, 0, 0, 'R');
                }
                $ry += 8.4;
            }
        }
        $this->SetY($y + $ch + 14);
    }

    private function drawChecks(): void
    {
        $modules = array_values($this->data['modules'] ?? []);
        if (!$modules) {
            return;
        }
        $gap = 4;
        $cw = ($this->contentW - 2 * $gap) / 3;
        $ch = 38;
        $this->ensureSpace(30 + $ch);
        $this->sectionTitle('Checks', 'Results by ', 'check.');

        $y = $this->GetY();
        foreach ($modules as $i => $m) {
            $col = $i % 3;
            if ($col === 0 && $i > 0) {
                $y += $ch + $gap;
                if ($y + $ch > $this->PageBreakTrigger) {
                    $this->AddPage();
                    $y = $this->GetY();
                }
            }
            $cx = self::MARGIN + $col * ($cw + $gap);
            $total = max(1, (int) $m['total']);
            $failing = (int) $m['fail'] + (int) $m['error'];
            $rate = $m['total'] > 0 ? round($m['pass'] / $m['total'] * 100) : 0;

            $this->roundedRect($cx, $y, $cw, $ch, 5, 'DF', '#ffffff', self::G200);
            $this->SetXY($cx + 5, $y + 5);
            $this->font('bricolage', 'B', 12, self::INK);
            $this->Cell($cw - 18, 6, $this->t(str_replace(' Audit', '', $m['label'])), 0, 0, 'L');
            $this->font('inter', '', 7.5, self::G400);
            $this->Cell(8, 6, str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 0, 0, 'R');

            $this->SetXY($cx + 5, $y + 11.5);
            $this->font('inter', '', 8, self::G500);
            $this->Cell($cw - 10, 4.5, $rate . '% of ' . number_format((int) $m['total']) . ' pages pass', 0, 0, 'L');

            $this->stackedBar($cx + 5, $y + 20, $cw - 10, 2.2, [
                [$m['pass'] / $total, '#16a34a'],
                [$m['warning'] / $total, '#f59e0b'],
                [$failing / $total, '#dc2626'],
            ]);

            // Counts in the bar's colours, same weight
            $this->SetXY($cx + 5, $y + 26.5);
            $parts = [
                [(int) $m['pass'] . ' pass', '#15803d'],
                [(int) $m['warning'] . ' warning', '#b45309'],
                [$failing . ' failing', '#b91c1c'],
            ];
            foreach ($parts as $j => [$txt, $tone]) {
                if ($j > 0) {
                    $this->font('inter', '', 7.5, self::G300);
                    $sep = $this->t(' · ');
                    $this->Cell($this->GetStringWidth($sep), 4.5, $sep, 0, 0, 'L');
                }
                $this->font('inter', 'B', 7.5, $tone);
                $this->Cell($this->GetStringWidth($txt), 4.5, $txt, 0, 0, 'L');
            }
        }
        $this->SetY($y + $ch + 14);
    }

    private function drawPages(): void
    {
        $pages = $this->data['pages'] ?? [];
        if (!$pages) {
            return;
        }
        $this->AddPage();
        $this->sectionTitle('Pages', 'Every page, ', 'every check.');

        // Legend
        $this->font('inter', '', 7.5, self::G500);
        $this->SetX(self::MARGIN);
        $lx = self::MARGIN;
        $ly = $this->GetY() - 3;
        foreach (['PASS' => '', 'WARNING' => '', 'FAIL' => '', 'ERROR' => "Couldn't check"] as $status => $label) {
            $this->pill($lx, $ly, 10, self::TONES[$status][2], $status);
            $lx += 12;
            if ($label !== '') {
                $this->SetXY($lx, $ly - 0.2);
                $this->font('inter', '', 7.5, self::G500);
                $this->Cell(30, 4.4, $label, 0, 0, 'L');
                $lx += $this->GetStringWidth($label) + 6;
            }
        }
        $this->SetXY($lx, $ly - 0.2);
        $this->font('inter', 'B', 8, self::G300);
        $this->Cell(4, 4.4, $this->t('—'), 0, 0, 'C');
        $this->font('inter', '', 7.5, self::G500);
        $this->Cell(30, 4.4, ' Not audited', 0, 0, 'L');
        $this->SetY($ly + 10);

        $urlW = $this->contentW - 7 * 15.2 - 8;
        $colW = 15.2;
        $rowH = 6.6;
        $count = min(count($pages), self::MAX_ROWS);
        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($this->withScheme($this->data['hero']['domain'] ?? ''), PHP_URL_HOST)));

        $this->tableHeader($urlW, $colW);
        for ($i = 0; $i < $count; $i++) {
            if ($this->GetY() + $rowH > $this->PageBreakTrigger) {
                $this->AddPage();
                $this->tableHeader($urlW, $colW);
            }
            $p = $pages[$i];
            $y = $this->GetY();
            $url = (string) ($p['original_url'] ?? '');
            $shown = $url;
            $urlHost = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
            if ($host !== '' && $urlHost === $host) {
                $path = (string) parse_url($url, PHP_URL_PATH);
                $query = parse_url($url, PHP_URL_QUERY);
                $shown = ($path !== '' ? $path : '/') . ($query ? '?' . $query : '');
            }

            $this->SetXY(self::MARGIN, $y);
            $this->font('inter', '', 6.5, self::G400);
            $this->Cell(8, $rowH, (string) ($i + 1), 0, 0, 'L');
            $this->font('inter', '', 7.5, self::G700);
            $this->Cell($urlW, $rowH, $this->fit($this->t($shown), $urlW - 3), 0, 0, 'L', false, $url);

            foreach (self::CHECKS as $c => [$key]) {
                $cx = self::MARGIN + 8 + $urlW + $c * $colW;
                $status = $p[$key . '_status'] ?? null;
                if ($status && isset(self::TONES[$status])) {
                    $this->pill($cx + ($colW - 10.5) / 2, $y + ($rowH - 4) / 2, 10.5, self::TONES[$status][2], $status);
                } else {
                    $this->SetXY($cx, $y);
                    $this->font('inter', 'B', 8, self::G300);
                    $this->Cell($colW, $rowH, $this->t('—'), 0, 0, 'C');
                }
            }
            $this->hline(self::MARGIN, $y + $rowH, $this->contentW, self::G100);
            $this->SetY($y + $rowH);
        }

        if (count($pages) > $count) {
            $this->Ln(4);
            $this->font('inter', '', 8, self::G500);
            $this->Cell(0, 5, 'Showing ' . number_format($count) . ' of ' . number_format(count($pages)) . ' pages. The live report has all of them.', 0, 1, 'L');
        }
    }

    private function drawClosing(): void
    {
        $this->Ln(10);
        $this->ensureSpace(30);
        $x = self::MARGIN;
        $y = $this->GetY();
        $this->roundedRect($x, $y, $this->contentW, 24, 6, 'F', self::ACCENT);
        $this->SetXY($x + 8, $y + 5.5);
        $this->font('bricolage', 'B', 13, '#ffffff');
        $this->Cell(120, 6.5, 'See the live report', 0, 2, 'L');
        $this->font('inter', '', 8, self::ACCENT_100);
        $this->Cell(120, 5, $this->fit($this->t($this->reportUrl), 118), 0, 0, 'L', false, $this->reportUrl);

        $bw = 38;
        $bx = $x + $this->contentW - 8 - $bw;
        $this->roundedRect($bx, $y + 7, $bw, 10, 5, 'F', '#ffffff');
        $this->SetXY($bx, $y + 7);
        $this->font('inter', 'B', 8.5, self::ACCENT);
        $this->Cell($bw, 10, 'Open report', 0, 0, 'C', false, $this->reportUrl);
        $this->SetY($y + 24);
    }

    // ------------------------------------------------------------------ pieces

    private function sectionTitle(string $eyebrow, string $lead, string $accent): void
    {
        $y = $this->GetY();
        $this->eyebrow($eyebrow, self::MARGIN, $y);
        $this->SetXY(self::MARGIN, $y + 4.5);
        $this->font('bricolage', 'B', 19, self::INK);
        $this->Cell($this->GetStringWidth($lead), 9, $lead, 0, 0, 'L');
        $this->SetTextColor(...$this->rgb(self::ACCENT));
        $this->Cell($this->GetStringWidth($accent) + 1, 9, $accent, 0, 0, 'L');
        $this->SetY($y + 19);
    }

    private function eyebrow(string $text, float $x, float $y): void
    {
        $this->SetDrawColor(...$this->rgb(self::ACCENT));
        $this->SetLineWidth(0.6);
        $this->_out('1 J');
        $this->Line($x, $y + 1.9, $x + 6, $y + 1.9);
        $this->_out('0 J');
        $this->SetLineWidth(0.2);
        $this->SetXY($x + 9, $y);
        $this->font('inter', 'B', 7, self::ACCENT_2);
        $this->spaced(strtoupper($text), 0.35);
    }

    private function tableHeader(float $urlW, float $colW): void
    {
        $y = $this->GetY();
        $this->SetXY(self::MARGIN, $y);
        $this->font('inter', 'B', 6.5, self::G500);
        $this->Cell(8, 7, '#', 0, 0, 'L');
        $this->Cell($urlW, 7, 'URL', 0, 0, 'L');
        foreach (self::CHECKS as [, $label]) {
            $this->Cell($colW, 7, $label, 0, 0, 'C');
        }
        $this->hline(self::MARGIN, $y + 7, $this->contentW, self::G300);
        $this->SetY($y + 7);
    }

    /** A tinted status pill with its label, like .s-badge on the site. */
    private function pill(float $x, float $y, float $w, string $label, string $status): void
    {
        [$tone, $tint] = self::TONES[$status] ?? [self::G500, self::G100];
        $this->roundedRect($x, $y, $w, 4, 2, 'F', $tint);
        $this->SetXY($x, $y);
        $this->font('inter', 'B', 6, $tone);
        $this->Cell($w, 4, $label, 0, 0, 'C');
    }

    private function stackedBar(float $x, float $y, float $w, float $h, array $segments): void
    {
        $this->roundedRect($x, $y, $w, $h, $h / 2, 'F', self::G100);
        $this->_out('q');
        $this->roundedRect($x, $y, $w, $h, $h / 2, 'CLIP');
        $sx = $x;
        foreach ($segments as [$frac, $color]) {
            $sw = $w * max(0, min(1, $frac));
            if ($sw <= 0) {
                continue;
            }
            $this->SetFillColor(...$this->rgb($color));
            $this->Rect($sx, $y, $sw, $h, 'F');
            $sx += $sw;
        }
        $this->_out('Q');
    }

    private function ring(float $cx, float $cy, float $r, float $width, float $frac, string $track, string $color): void
    {
        $k = $this->k;
        $H = $this->h;
        $this->SetLineWidth($width);
        $this->SetDrawColor(...$this->rgb($track));
        $this->arcPath($cx, $cy, $r, 1.0);
        $frac = max(0, min(1, $frac));
        if ($frac > 0) {
            $this->SetDrawColor(...$this->rgb($color));
            $this->_out('1 J');
            $this->arcPath($cx, $cy, $r, $frac);
            $this->_out('0 J');
        }
        $this->SetLineWidth(0.2);
    }

    /** Stroke an arc clockwise from 12 o'clock covering $frac of the circle. */
    private function arcPath(float $cx, float $cy, float $r, float $frac): void
    {
        $k = $this->k;
        $H = $this->h;
        $steps = max(8, (int) ceil(160 * $frac));
        $ops = [];
        for ($i = 0; $i <= $steps; $i++) {
            $a = 2 * M_PI * $frac * $i / $steps;
            $px = $cx + $r * sin($a);
            $py = $cy - $r * cos($a);
            $ops[] = sprintf('%.2F %.2F %s', $px * $k, ($H - $py) * $k, $i === 0 ? 'm' : 'l');
        }
        $this->_out(implode(' ', $ops) . ' S');
    }

    private function circle(float $cx, float $cy, float $r, string $fill): void
    {
        $this->roundedRect($cx - $r, $cy - $r, 2 * $r, 2 * $r, $r, 'F', $fill);
    }

    /**
     * Rounded rectangle. Style: F (fill), D (stroke), DF (both) or CLIP
     * (set as clipping path; wrap in q/Q).
     */
    private function roundedRect(float $x, float $y, float $w, float $h, float $r, string $style = 'D', ?string $fill = null, ?string $stroke = null): void
    {
        if ($fill) {
            $this->SetFillColor(...$this->rgb($fill));
        }
        if ($stroke) {
            $this->SetDrawColor(...$this->rgb($stroke));
            $this->SetLineWidth(0.25);
        }
        $op = ['F' => 'f', 'DF' => 'B', 'FD' => 'B', 'CLIP' => 'W n'][$style] ?? 'S';
        $k = $this->k;
        $hp = $this->h;
        $r = min($r, $w / 2, $h / 2);
        $c = 4 / 3 * (sqrt(2) - 1) * $r;
        $p = fn($px, $py) => sprintf('%.2F %.2F', $px * $k, ($hp - $py) * $k);
        $s = $p($x + $r, $y) . ' m ';
        $s .= $p($x + $w - $r, $y) . ' l ';
        $s .= $p($x + $w - $r + $c, $y) . ' ' . $p($x + $w, $y + $r - $c) . ' ' . $p($x + $w, $y + $r) . ' c ';
        $s .= $p($x + $w, $y + $h - $r) . ' l ';
        $s .= $p($x + $w, $y + $h - $r + $c) . ' ' . $p($x + $w - $r + $c, $y + $h) . ' ' . $p($x + $w - $r, $y + $h) . ' c ';
        $s .= $p($x + $r, $y + $h) . ' l ';
        $s .= $p($x + $r - $c, $y + $h) . ' ' . $p($x, $y + $h - $r + $c) . ' ' . $p($x, $y + $h - $r) . ' c ';
        $s .= $p($x, $y + $r) . ' l ';
        $s .= $p($x, $y + $r - $c) . ' ' . $p($x + $r - $c, $y) . ' ' . $p($x + $r, $y) . ' c ';
        $this->_out($s . $op);
    }

    private function hline(float $x, float $y, float $w, string $color): void
    {
        $this->SetDrawColor(...$this->rgb($color));
        $this->SetLineWidth(0.2);
        $this->Line($x, $y, $x + $w, $y);
    }

    private function vline(float $x, float $y, float $h, string $color): void
    {
        $this->SetDrawColor(...$this->rgb($color));
        $this->SetLineWidth(0.2);
        $this->Line($x, $y, $x, $y + $h);
    }

    /** Text with letter spacing (PDF Tc operator), as a single cell. */
    private function spaced(string $text, float $spacing): void
    {
        $w = $this->GetStringWidth($text) + $spacing * strlen($text);
        $this->_out(sprintf('%.3F Tc', $spacing * $this->k));
        $this->Cell($w, 4, $text, 0, 0, 'L');
        $this->_out('0 Tc');
    }

    private function font(string $family, string $style, float $size, string $color): void
    {
        $this->SetFont($family, $style, $size);
        $this->SetTextColor(...$this->rgb($color));
    }

    private function ensureSpace(float $h): void
    {
        if ($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage();
        }
    }

    /** Largest font size (down to $min) at which every string fits $w. */
    private function fitSize(string $family, string $style, array $texts, float $max, float $min, float $w): float
    {
        for ($size = $max; $size > $min; $size -= 1) {
            $this->SetFont($family, $style, $size);
            $widest = max(array_map(fn($t) => $this->GetStringWidth($t), $texts));
            if ($widest <= $w) {
                return $size;
            }
        }
        return $min;
    }

    /** Truncate (cp1252) text with an ellipsis to fit $w at the current font. */
    private function fit(string $text, float $w): string
    {
        if ($this->GetStringWidth($text) <= $w) {
            return $text;
        }
        $ell = "\x85";
        while ($text !== '' && $this->GetStringWidth($text . $ell) > $w) {
            $text = substr($text, 0, -1);
        }
        return $text . $ell;
    }

    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private function displayDomain(): string
    {
        $d = (string) ($this->data['hero']['domain'] ?? '');
        return rtrim(preg_replace('#^https?://#i', '', $d), '/');
    }

    private function withScheme(string $d): string
    {
        return preg_match('#^[a-z][a-z0-9+.-]*://#i', $d) ? $d : 'https://' . $d;
    }

    private function initials(string $name): string
    {
        return class_exists(\App\Models\User::class) ? \App\Models\User::initials($name) : strtoupper(substr($name, 0, 2));
    }

    /** UTF-8 to the cp1252 encoding the embedded fonts use. */
    private function t($value): string
    {
        $value = (string) $value;
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $value);
            if ($converted !== false) {
                return $converted;
            }
        }
        return function_exists('mb_convert_encoding') ? mb_convert_encoding($value, 'Windows-1252', 'UTF-8') : $value;
    }
}

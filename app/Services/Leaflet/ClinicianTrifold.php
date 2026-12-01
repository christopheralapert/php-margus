<?php

namespace App\Services\Leaflet;

use App\Services\Clinician\ClinicianSafety;
use App\Support\Sentences;
use App\Support\Settings;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

final class ClinicianTrifold
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly Settings $settings,
        private readonly ClinicianSafety $safety,
    ) {}

    /** @return array<string, string> A one-page PDF for each physical panel. */
    public function layout(LeafletDocument $doc, array $panels, string $css): array
    {
        $count = count($doc->sections);
        $padding = config('leaflet.trifold.padding');
        $widths = array_combine(array_keys($panels), array_map(
            fn (int $width): int => $width - 2 * $padding,
            [...config('leaflet.trifold.outside'), ...config('leaflet.trifold.inside')],
        ));
        $settings = $this->settings;
        $timeline = collect($panels['timeline'])->groupBy('group')->values()->all();
        $followUps = collect($doc->sections)->groupBy(fn (array $section): string => trim($doc->text($section['procedure'], 'follow_up')))
            ->except([''])->map(fn ($sections, string $copy): array => [
                'label' => $count > 1 && $sections->count() < $count
                    ? $sections->map(fn (array $section): string => $doc->text($section['procedure'], 'name'))->implode(' · ')
                    : null,
                'text' => $copy,
            ])->values()->all();
        $cardGroups = collect($panels['cards'])->groupBy('group')->map(fn ($items) => $items
            ->sortBy('priority')
            ->unique(fn (array $item): string => $item['merge_key'] ?? $this->adviceTextKey($item))
            ->unique($this->adviceTextKey(...))
            ->values());
        $cards = $cardGroups->flatMap(fn ($items) => $items->take(6))->values()->all();
        $topicGroups = collect($panels['topics'])->groupBy('group');
        $topics = $topicGroups->flatMap(fn ($items) => $items
            ->sortByDesc(fn (array $item): bool => $this->safety->isRequiredAdvice($item['text'], $doc->locale))
            ->take(2)->values())->values()->all();
        $shortened = count($cards) < $cardGroups->sum(fn ($items): int => $items->count());
        $shortened = $shortened || count($topics) < count($panels['topics']);
        $split = (int) ceil($count / 2);
        $length = array_sum(array_map(fn (array $block): int => mb_strlen($block['text']), [...$cards, ...$topics, ...$panels['redflags']]));
        $density = match (true) {
            $count >= 5 || $length > 2600 => 2,
            $count >= 3 || $length > 1300 => 1,
            default => 0,
        };
        [$size, $leading] = [[10.5, 14], [10, 13], [9.5, 12]][$density];
        $css .= "\nbody, td { font-size: {$size}pt; line-height: {$leading}pt; }";
        $css .= file_get_contents(resource_path('pdf/css/clinician-trifold.css'));
        $measure = $this->renderer->createMpdf();
        $measure->SetFont(PdfRenderer::DEFAULT_FONT, '', $size);

        $prepareTimeline = function (array $groups, int $width) use ($doc, $measure, &$shortened): array {
            foreach ($groups as $index => $group) {
                $groups[$index] = $group->map(function (array $block) use ($doc, $measure, $width, &$shortened): array {
                    if (isset($block['summary'])) {
                        $block['summary'] = $this->shorten($measure, $block['summary'], $width - 3, 2, $shortened);
                    } elseif (filled($block['short'])) {
                        $block['text'] = $block['short'];
                    } else {
                        $sentences = array_filter(Sentences::split($block['text'], $doc->locale), Sentences::isComplete(...));
                        $firstSentence = reset($sentences) ?: $block['text'];
                        $measure->SetFont('', 'B');
                        $labelWidth = $measure->GetStringWidth($block['label'].' · ');
                        $measure->SetFont('', '');
                        $available = $width - 3 - $labelWidth;
                        $block['text'] = $measure->GetStringWidth($firstSentence) <= $available
                            ? $firstSentence
                            : $this->shorten($measure, $firstSentence, $available, 1, $shortened);
                    }

                    return $block;
                });
            }

            return $groups;
        };
        $leftTimeline = $prepareTimeline(array_slice($timeline, 0, $split), $widths['timeline']);
        $middleTimeline = $prepareTimeline(array_slice($timeline, $split), $widths['cards']);
        foreach ($followUps as &$item) {
            $item['text'] = $this->shorten($measure, $item['text'], $widths['back'] - 9, 2, $shortened);
        }
        unset($item);
        foreach ($cards as &$card) {
            $card['text'] = $this->shorten($measure, $card['text'], $widths['topics'] - 16, 2, $shortened);
        }
        unset($card);
        foreach ($topics as &$topic) {
            if ($topic['group'] !== 'pain') {
                $topic['text'] = $this->shorten($measure, $topic['text'], $widths['topics'] - 10, 2, $shortened);
            }
        }
        unset($topic);
        $everyday = collect($topics)->groupBy('group')->except(['pain'])->values();
        $leftTopics = $everyday->take(1)->collapse()->all();
        $middleTopics = $everyday->skip(2)->collapse()->all();
        $rightTopics = $everyday->slice(1, 1)->collapse()->all();
        $pain = array_values(array_filter($topics, fn (array $topic): bool => $topic['group'] === 'pain'));

        $render = function (string $slot, string $kind, array $blocks = [], array $procedureGroups = [], array $followUps = [], bool $notice = false) use ($doc, $css, $widths, $padding, $settings): string {
            $width = $widths[$slot];
            $bottom = $slot === 'cover' ? 16 : $padding;
            $artWidth = count($doc->sections) === 1 ? 24 : 0;
            $truncated = false;
            $html = view('pdf.trifold.panel', compact('doc', 'settings', 'kind', 'blocks', 'procedureGroups', 'followUps', 'artWidth', 'truncated', 'notice'))->render();

            // Increase the logical canvas only when a panel still overflows.
            // The sheet imports the whole canvas at the physical panel size.
            for ($scale = 1; ; $scale *= 1.15) {
                $panel = $this->renderer->createMpdf(overrides: [
                    'format' => [$width * $scale, 210 * $scale],
                    'margin_top' => $padding * $scale, 'margin_bottom' => $bottom * $scale,
                    'margin_left' => 0, 'margin_right' => 0, 'margin_header' => 0, 'margin_footer' => 0,
                    'shrink_tables_to_fit' => 1,
                ]);
                $panel->WriteHTML($css, HTMLParserMode::HEADER_CSS);
                $panel->WriteHTML($html, HTMLParserMode::HTML_BODY);
                if ($panel->page === 1 && $panel->y <= (210 - $bottom) * $scale) {
                    return $panel->Output('', Destination::STRING_RETURN);
                }
            }
        };

        return [
            'redflags' => $render('redflags', 'redflags', $panels['redflags']),
            'back' => $render('back', 'back', followUps: $count > 1 ? $followUps : [], notice: $shortened),
            'cover' => $render('cover', 'cover'),
            'timeline' => $render('timeline', 'compact-timeline', $count > 1 ? $leftTopics : [], $leftTimeline),
            'cards' => $count === 1
                ? $render('cards', 'cards', $cards)
                : $render('cards', 'compact-timeline', $middleTopics, $middleTimeline),
            'topics' => $render('topics', 'cards', $count === 1 ? $topics : [...$cards, ...$pain, ...$rightTopics], followUps: $count === 1 ? $followUps : []),
        ];
    }

    private function adviceTextKey(array $item): string
    {
        return mb_strtolower(trim(preg_replace('/[\s\p{P}]+/u', ' ', $item['text'])));
    }

    private function shorten(Mpdf $measure, string $text, float $width, int $lines, bool &$shortened): string
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $line = '';
        $fitted = [];
        $usedLines = 1;
        foreach ($words as $index => $word) {
            $next = ltrim($line.' '.$word);
            $suffix = $index === array_key_last($words) ? '' : '…';
            if ($measure->GetStringWidth($next.($usedLines === $lines ? $suffix : '')) <= $width) {
                $line = $next;

                continue;
            }
            if ($usedLines === $lines || $measure->GetStringWidth($word.$suffix) > $width) {
                $shortened = true;
                $prefix = implode(' ', [...$fitted, $line]);
                if (preg_match('/^(.+?[.!?])\s+\p{Lu}/u', $prefix, $sentence)) {
                    return rtrim($sentence[1], '.').'…';
                }

                return rtrim($prefix, ' ,;:').'…';
            }
            $fitted[] = $line;
            $line = $word;
            $usedLines++;
        }

        return implode(' ', [...$fitted, $line]);
    }
}

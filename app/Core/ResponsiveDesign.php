<?php
declare(strict_types=1);

namespace App\Core;

/** Sparse, property-level overrides stored in the section settings. */
final class ResponsiveDesign
{
    public const DEVICES = ['desktop', 'tablet', 'mobile'];

    public static function fields(): array
    {
        static $definitions;
        if ($definitions !== null) return $definitions;
        $fields = [];
        foreach (['margin', 'padding'] as $box) {
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                $fields["$box-$side"] = $box === 'margin' ? 'margin' : 'length';
            }
        }
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $fields["border-$side-width"] = 'border-length';
            $fields["border-$side-color"] = 'color';
            $fields["border-$side-style"] = ['none', 'solid', 'dashed', 'dotted', 'double'];
        }
        foreach (['top-left', 'top-right', 'bottom-right', 'bottom-left'] as $corner) {
            $fields["border-$corner-radius"] = 'length';
        }
        foreach (['title', 'body', 'button'] as $target) {
            foreach (self::typography() as $name => [$type]) $fields["$target-$name"] = $type;
            $fields["$target-mode"] = ['fixed', 'fluid'];
            $fields["$target-min"] = $fields["$target-max"] = 'font-px';
        }
        return $definitions = $fields + [
            'min-width' => 'length', 'width' => 'length', 'max-width' => 'length',
            'min-height' => 'length', 'height' => 'length', 'max-height' => 'length',
            'title-size' => 'length', 'row-gap' => 'length', 'column-gap' => 'length',
            'columns' => ['1', '2', '3', '4', '5', '6'],
            'visibility' => ['hidden', 'visible'],
            'border-radius' => 'length', 'border-width' => 'border-length',
            'border-style' => ['none', 'solid', 'dashed', 'dotted', 'double'],
            'border-color' => 'color', 'background-color' => 'color',
            'text-align' => ['left', 'center', 'right', 'justify'],
            'overflow' => ['visible', 'hidden', 'clip', 'auto'],
            'box-shadow' => ['none', 'soft', 'medium', 'raised', 'floating', 'custom'],
            'shadow-x' => 'shadow-offset', 'shadow-y' => 'shadow-offset',
            'shadow-blur' => 'shadow-length', 'shadow-spread' => 'shadow-offset',
            'shadow-color' => 'color', 'shadow-mode' => ['outer', 'inset'],
            'background_media_id' => 'media',
            'background-size' => ['cover', 'contain', 'auto'],
            'background-repeat' => ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'],
            'background-position' => ['center', 'top', 'right', 'bottom', 'left'],
            'gradient-mode' => ['none', 'linear', 'radial'],
            'gradient-angle' => 'angle',
            'gradient-start' => 'color', 'gradient-end' => 'color',
            'gradient-start-position' => 'percentage', 'gradient-end-position' => 'percentage',
            'gradient-stops' => 'gradient-stops',
            'hover-text-color' => 'color', 'hover-background-color' => 'color',
            'focus-text-color' => 'color', 'focus-background-color' => 'color',
            'focus-ring-color' => 'color',

            'split-proportion' => ['equal', 'one-third', 'two-thirds'],
            'split-order' => ['original', 'reverse'],
            'split-layout' => ['columns', 'stacked'],
            'items-align' => ['start', 'center', 'end', 'stretch'],
            'items-justify' => ['start', 'center', 'end', 'space-between', 'space-around', 'space-evenly'],

        ];
    }

    private static function typography(): array
    {
        return [
            'family' => [['system-ui', 'serif', 'sans-serif', 'monospace', ...array_map('strtolower', BrandingPresenter::ALLOWED_FONTS)], 'font-family'],
            'size' => ['length', 'font-size'],
            'weight' => [['300', '400', '500', '600', '700', '800', '900'], 'font-weight'],
            'color' => ['color', 'color'],
            'transform' => [['none', 'uppercase', 'lowercase', 'capitalize'], 'text-transform'],
            'style' => [['normal', 'italic'], 'font-style'],
            'decoration' => [['none', 'underline', 'line-through'], 'text-decoration-line'],
            'letter-spacing' => ['shadow-offset', 'letter-spacing'],
            'word-spacing' => ['shadow-offset', 'word-spacing'],
            'alignment' => [['left', 'center', 'right', 'justify'], 'text-align'],
            'line-height' => [['1', '1.1', '1.2', '1.3', '1.4', '1.5', '1.75', '2'], 'line-height'],
        ];
    }

    public static function normalize(mixed $input, ?bool &$invalid = null): array
    {
        $invalid = !is_array($input);
        if ($invalid) return [];
        $design = [];
        $fields = self::fields();
        foreach ($input as $device => $overrides) {
            if (!in_array($device, self::DEVICES, true) || !is_array($overrides)) {
                $invalid = true;
                continue;
            }
            foreach ($overrides as $property => $raw) {
                if (!isset($fields[$property]) || !is_string($raw)) {
                    $invalid = true;
                    continue;
                }
                $value = strtolower(trim($raw));
                if ($value === '') continue;
                $rule = $fields[$property];
                $valid = match (true) {
                    is_array($rule) => in_array($value, $rule, true),
                    $rule === 'media' => preg_match('/\A[1-9][0-9]{0,8}\z/', $value) === 1,
                    $rule === 'angle' => preg_match('/\A(?:[0-9]{1,3})deg\z/', $value) === 1 && (int) $value <= 360,
                    $rule === 'percentage' => preg_match('/\A[0-9]{1,3}%\z/', $value) === 1 && (int) $value <= 100,
                    $rule === 'font-px' => preg_match('/\A[0-9]{1,3}px\z/', $value) === 1 && (int) $value <= 240 && (int) $value >= 8,
                    in_array($rule, ['shadow-offset', 'shadow-length'], true) => preg_match('/\A-?[0-9]{1,3}px\z/', $value) === 1
                        && abs((int) $value) <= 120 && ($rule === 'shadow-offset' || (int) $value >= 0),
                    $rule === 'color' => preg_match('/\A#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\z/', $value) === 1,
                    $rule === 'gradient-stops' => self::validGradientStops($value),
                    ($rule === 'margin' || in_array($property, ['width', 'height'], true)) && $value === 'auto' => true,
                    default => preg_match('/\A(-?\d{1,4}(?:\.\d{1,2})?)(px|%|rem|em|vw|vh)?\z/', $value, $parts) === 1
                        && abs((float) $parts[1]) <= 2000
                        && ($rule === 'margin' || (float) $parts[1] >= 0)
                        && (isset($parts[2]) || (float) $parts[1] === 0.0)
                        && ($rule !== 'border-length' || in_array($parts[2] ?? '', ['', 'px', 'em', 'rem'], true)),
                };
                if ($valid) $design[$device][$property] = $value;
                else $invalid = true;
            }
        }
        return $design;
    }

    private static function validGradientStops(string $value): bool
    {
        $parts = explode(',', $value);
        if (count($parts) < 2 || count($parts) > 8) return false;
        $last = -1;
        foreach ($parts as $part) {
            if (!preg_match('/\A\s*(#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8})\s*@\s*(100|[0-9]{1,2})%\s*\z/i', $part, $match)) return false;
            $position = (int) $match[2];
            if ($position < $last) return false;
            $last = $position;
        }
        return true;
    }

    private static function gradientStops(string $value): string
    {
        $stops = [];
        foreach (explode(',', $value) as $part) {
            preg_match('/\A\s*(#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8})\s*@\s*(100|[0-9]{1,2})%\s*\z/i', $part, $match);
            $stops[] = strtolower($match[1]) . ' ' . (int) $match[2] . '%';
        }
        return implode(',', $stops);
    }

    /** Responsive values are the most specific user choice and must override
     * the section's sanitized inline defaults on the rendered section root. */
    private static function important(string $declarations): string
    {
        return str_replace(';', ' !important;', $declarations);
    }

    public static function scope(int $id): string
    {
        return 'pb-design-' . ($id < 0 ? '0' : '1') . abs($id);
    }

    public static function imageUrl(?object $media): ?string
    {
        if (($media->kind ?? '') !== 'image' || !empty($media->deleted_at)) return null;
        $url = (string) ($media->url ?? '');
        if (!preg_match('~\Ahttps?://[a-zA-Z0-9.:-]+(?:/[a-zA-Z0-9_/%.-]*)?\z~', URLROOT)) return null;
        if (str_starts_with($url, URLROOT . '/')) $url = substr($url, strlen(URLROOT));
        return preg_match('~\A/(?:uploads|imag)/[a-zA-Z0-9_./%-]+\z~D', $url)
            && !str_contains(rawurldecode($url), '..') ? URLROOT . $url : null;
    }

    public static function css(string $scope, array $design, array $media = []): string
    {
        if (!$design || !preg_match('/\Apb-design-\d+\z/', $scope)) return '';
        $design = self::normalize($design);
        $css = '';
        $effective = [];
        foreach (self::DEVICES as $device) {
            $declarations = '';
            $title = '';
            $typeDeclarations = ['body' => '', 'button' => ''];
            $typeChanged = [];
            $split = '';
            $splitOrder = null;
            $effective = array_replace($effective, $design[$device] ?? []);
            $effects = [];
            $interaction = [];
            $grid = '';
            $visibility = null;
            foreach ($design[$device] ?? [] as $property => $value) {
                if ($property === 'background_media_id') {
                    $effects[] = 'gradient';
                    continue;
                }
                if ($property === 'title-size') {
                    $typeChanged['title'] = true;
                    $title .= "font-size:$value;";
                    continue;
                }
                if (preg_match('/\A(hover|focus)-(text-color|background-color|ring-color)\z/', $property, $state)) {
                    $declaration = match ($state[2]) {
                        'text-color' => "color:$value;",
                        'background-color' => "background-color:$value;",
                        'ring-color' => "outline:3px solid $value;outline-offset:2px;",
                    };
                    $interaction[$state[1]] = ($interaction[$state[1]] ?? '') . $declaration;
                    continue;
                }
                if (preg_match('/\A(title|body|button)-(.+)\z/', $property, $typePart)
                    && isset(self::typography()[$typePart[2]])) {
                    $typeChanged[$typePart[1]] = true;
                    $cssProperty = self::typography()[$typePart[2]][1];
                    if ($typePart[2] === 'family' && str_contains($value, ' ')) $value = '"' . $value . '"';
                    if ($typePart[2] !== 'size') {
                        if ($typePart[1] === 'title') $title .= "$cssProperty:$value;";
                        else $typeDeclarations[$typePart[1]] .= "$cssProperty:$value;";
                    }
                    continue;
                }
                if (preg_match('/\A(title|body|button)-(mode|min|max)\z/', $property, $typePart)) {
                    $typeChanged[$typePart[1]] = true;
                    continue;
                }
                if (in_array($property, ['split-proportion', 'split-layout'], true)) {
                    $tracks = match ($effective['split-proportion'] ?? 'equal') {
                        'one-third' => 'minmax(0,1fr) minmax(0,2fr)',
                        'two-thirds' => 'minmax(0,2fr) minmax(0,1fr)',
                        default => 'repeat(2,minmax(0,1fr))',
                    };
                    if (($effective['split-layout'] ?? '') === 'stacked') $tracks = 'minmax(0,1fr)';
                    $split = "grid-template-columns:$tracks;";
                    continue;
                }
                if ($property === 'split-order') {
                    $splitOrder = $value === 'reverse' ? 1 : 0;
                    continue;
                }
                if (in_array($property, ['items-align', 'items-justify'], true)) {
                    $cssProperty = $property === 'items-align' ? 'align-items' : 'justify-content';
                    $grid .= "$cssProperty:$value;";
                    continue;
                }
                if (str_starts_with($property, 'title-') || str_starts_with($property, 'shadow-') || str_starts_with($property, 'gradient-')) {
                    $effects[] = explode('-', $property, 2)[0];
                    continue;
                }
                if ($property === 'visibility') {
                    $visibility = $value;
                    continue;
                }
                if ($property === 'columns') {
                    $grid .= "grid-template-columns:repeat($value,minmax(0,1fr));";
                    continue;
                }
                if (in_array($property, ['row-gap', 'column-gap'], true)) {
                    $grid .= "$property:$value;";
                    continue;
                }
                if ($property === 'box-shadow') $effects[] = 'shadow';
                else $declarations .= "$property:$value;";
            }
            foreach (array_keys($typeChanged) as $target) {
                $mode = $effective["$target-mode"] ?? '';
                if (array_key_exists("$target-size", $design[$device] ?? [])
                    && !array_key_exists("$target-mode", $design[$device] ?? [])) {
                    // A size explicitly entered at this breakpoint is a fixed
                    // override, even when a broader breakpoint uses fluid sizing.
                    $mode = 'fixed';
                }
                if ($mode === '' && isset($effective["$target-size"])) $mode = 'fixed';
                $size = null;
                if ($mode === 'fluid') {
                    $min = (int) ($effective["$target-min"] ?? ($target === 'title' ? '24px' : '14px'));
                    $max = max($min, (int) ($effective["$target-max"] ?? ($target === 'title' ? '64px' : '22px')));
                    $slope = ($max - $min) / 11.2;
                    $offset = $min - $slope * 3.2;
                    $size = sprintf('clamp(%dpx,calc(%.4Fpx + %.4Fvw),%dpx)', $min, $offset, $slope, $max);
                } elseif ($mode === 'fixed') {
                    $size = $effective["$target-size"] ?? null;
                }
                if ($size === null) continue;
                if ($target === 'title') $title .= "font-size:$size;";
                else $typeDeclarations[$target] .= "font-size:$size;";
            }
            if (in_array('gradient', $effects, true)) {
                $start = ($effective['gradient-start'] ?? '#fff') . ' ' . ($effective['gradient-start-position'] ?? '0%');
                $end = ($effective['gradient-end'] ?? '#000') . ' ' . ($effective['gradient-end-position'] ?? '100%');
                $angle = $effective['gradient-angle'] ?? '180deg';
                $stops = isset($effective['gradient-stops']) ? self::gradientStops($effective['gradient-stops']) : "$start,$end";
                $image = match ($effective['gradient-mode'] ?? '') {
                    'linear' => "linear-gradient($angle,$stops)",
                    'radial' => "radial-gradient(circle,$stops)",
                    default => 'none',
                };
                $url = self::imageUrl($media[(int) ($effective['background_media_id'] ?? 0)] ?? null);
                $layers = $image === 'none' ? [] : [$image];
                if ($url !== null) $layers[] = 'url("' . $url . '")';
                $declarations .= 'background-image:' . ($layers ? implode(',', $layers) : 'none') . ';';
            }
            if (in_array('shadow', $effects, true)) {
                $inset = ($effective['shadow-mode'] ?? 'outer') === 'inset' ? 'inset ' : '';
                $shadow = implode(' ', [
                    $effective['shadow-x'] ?? '0px', $effective['shadow-y'] ?? '4px',
                    $effective['shadow-blur'] ?? '16px', $effective['shadow-spread'] ?? '0px',
                    $effective['shadow-color'] ?? '#0003',
                ]);
                $value = match ($effective['box-shadow'] ?? '') {
                    'soft' => '0 2px 8px #0002',
                    'medium' => '0 5px 18px #0003',
                    'raised' => '0 10px 30px #0004',
                    'floating' => '0 16px 36px #0005',
                    'custom' => $inset . $shadow,
                    default => 'none',
                };
                $declarations .= "box-shadow:$value;";
            }
            if ($declarations === '' && $title === '' && $grid === '' && $visibility === null && !$interaction
                && $split === '' && $splitOrder === null && !array_filter($typeDeclarations)) continue;
            $root = ".pb-section-wrap.$scope > :is(section,article,div)";
            $rule = $declarations === '' ? '' : $root . '{' . self::important($declarations) . '}';
            if ($title !== '') {
                $rule .= ".pb-section-wrap.$scope :is(.section-title-size--compact,.section-title-size--normal,.section-title-size--large,.section-title-size--featured){" . self::important($title) . '}';
            }
            if ($typeDeclarations['body'] !== '') {
                $rule .= ".pb-section-wrap.$scope :is(p,.eolo-rich-content,.hero-subtitle,.split-body){" . self::important($typeDeclarations['body']) . '}';
            }
            if ($typeDeclarations['button'] !== '') {
                $rule .= ".pb-section-wrap.$scope :is(a.btn,button.btn,.ch-cta){" . self::important($typeDeclarations['button']) . '}';
            }
            if ($grid !== '') {
                $rule .= ".pb-section-wrap.$scope :is(.grid-strategy,.img-gallery,.product-gallery-grid,.split-layout){" . self::important($grid) . '}';
            }
            if ($split !== '') $rule .= ".pb-section-wrap.$scope .split-layout{" . self::important($split) . '}';
            if ($splitOrder !== null) {
                $rule .= ".pb-section-wrap.$scope .split-layout{direction:ltr !important;}";
                $rule .= ".pb-section-wrap.$scope .split-layout>.split-image{order:$splitOrder !important;}";
                $rule .= ".pb-section-wrap.$scope .split-layout>.split-text{order:0 !important;}";
            }
            if ($visibility !== null) {
                $display = $visibility === 'hidden' ? 'none' : 'block';
                $rule .= ".pb-section-wrap.$scope{display:$display;}";
            }
            foreach ($interaction as $state => $declarations) {
                $pseudo = $state === 'focus' ? 'focus-visible' : 'hover';
                $rule .= ".pb-section-wrap.$scope :is(a.btn,button.btn):$pseudo{" . self::important($declarations) . '}';
            }
            $css .= match ($device) {
                'tablet' => '@media (width < 1025px){' . $rule . '}',
                'mobile' => '@media (width < 768px){' . $rule . '}',
                default => $rule,
            };
        }
        return $css;
    }
}

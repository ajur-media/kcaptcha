<?php

namespace AJUR\Template;

/**
 * KCAPTCHA PROJECT
 *
 * Automatic test to tell computers and humans apart
 */
class KCaptcha implements KCaptchaInterface
{
    private array $timing = [];

    /**
     * @var string
     */
    private string $alphabet = "0123456789abcdefghijklmnopqrstuvwxyz"; # do not change without changing font files!

    /**
     * symbols used to draw CAPTCHA
     *
     * "0123456789"; #digits
     * "23456789abcdegkmnpqsuvxyz"; #alphabet without similar symbols (o=0, 1=l, i=j, t=f)
     *
     * @var string
     */
    private string $allowed_symbols = "23456789abcdegikpqsvxyz"; #alphabet without similar symbols (o=0, 1=l, i=j, t=f)

    /**
     * folder with fonts
     *
     * @var string
     */
    private string $fontsdir = 'fonts';

    // CAPTCHA image size (you do not need to change it, this parameters is optimal)
    /**
     * @var int
     */
    private int $width = 160;

    /**
     * @var int
     */
    private int $height = 80;

    /**
     * @var int
     */
    private int $length = 5;

    /**
     * symbol's vertical fluctuation amplitude
     *
     * @var int
     */
    private int $fluctuation_amplitude = 8;

    /**
     * White noise density (0 - no)
     *
     * @var float
     */
    private float $white_noise_density = 1 / 6;

    /**
     * Black noise density (0 - no)
     *
     * @var float
     */
    private float $black_noise_density = 1 / 30;

    /**
     * increase safety by prevention of spaces between symbols
     *
     * @var bool
     */
    private bool $no_spaces = true;

    #
    /**
     * show credits
     * set false to remove credits line. Credits string adds 12 pixels to image height
     *
     * @var bool
     */
    private bool $show_credits = false;

    /**
     * Credit string
     * if empty, HTTP_HOST will be shown
     *
     * @var string
     */
    private string $credits = 'www.captcha.ru';

    /**
     * @var array
     */
    private array $foreground_color;

    /**
     * @var array
     */
    private array $background_color;

    /**
     * JPEG quality of CAPTCHA image (bigger is better quality, but larger file size)
     *
     * @var int
     */
    private int $jpeg_quality = 90;

    /**
     * @var int (-1 default, 0..9)
     */
    private int $png_quality = -1;

    /**
     * generates key string and image
     *
     * @var string
     */
    private string $keystring;

    /**
     * @var false|\GdImage|resource
     */
    private $image_resource;

    /**
     * @var string
     */
    private string $imageType = 'jpeg';

    /**
     * FONTS
     */
    /**
     * Доступные шрифтовые файлы
     * @var array
     */
    private array $available_font_files = [];

    /**
     * @var array Загруженные шрифты (width, height, metrics)
     */
    private array $fonts = [];

    /**
     * Кэш загруженных шрифтов в пределах одного запроса (или процесса для long-running worker)
     * @var array
     */
    private static array $font_cache = [];

    /**
     * Количество загруженных шрифтов
     *
     * @var int
     */
    private int $fonts_count = 0;

    /**
     * @var bool
     */
    private bool $use_distortion = true;

    /**
     * Запрещенные комбинации символов в строке. Запрещенные, поскольку сливаются и малоотличимы друг от друга.
     * @var string
     */
    private string $key_string_forbidden_symbols = '/cp|cb|ck|c6|c9|rn|rm|mm|co|do|cl|db|qp|qb|dp|ww/';

    /**
     *
     * @param array $config
     */
    public function __construct(array $config = [])
    {
        $this->timing['current'] = \microtime(true);
        
        # CAPTCHA string length
        $this->length = \mt_rand(5, 7); # random 5 or 6 or 7

        # CAPTCHA image colors (RGB, 0-255)
        //$this->foreground_color = array(0, 0, 0);
        //$background_color = array(220, 230, 255);
        $this->foreground_color = array(
            \mt_rand(0, 80),
            \mt_rand(0, 80),
            \mt_rand(0, 80)
        );
        $this->background_color = array(
            \mt_rand(220, 255),
            \mt_rand(220, 255),
            \mt_rand(220, 255)
        );

        $configurable_options = [
            'length',
            'width', 'height',
            'fluctuation_amplitude',
            'white_noise_density',
            'black_noise_density',
            'use_distortion',
            'no_spaces',
            'show_credits', 'credits',
            'foreground_color', 'background_color',
            'jpeg_quality', 'png_quality'
        ];

        foreach ($config as $key => $value) {
            if (\in_array($key, $configurable_options)) {
                $this->{$key} = $value;
            }
        }

        if (\array_key_exists('imageType', $config) && \in_array($config['imageType'], ['jpg', 'jpeg', 'gif', 'png'])) {
            $this->imageType = $config['imageType'];
        }

        $this->jpeg_quality = self::toRange($this->jpeg_quality, 1, 100);
        $this->png_quality = self::toRange($this->png_quality, -1, 9);

        $this->timing['init'] = \number_format(microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        $this->loadRandomFont();

        $this->timing['loadfonts'] = \number_format(microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        do {
            // generating random keystring
            while (true) {
                $this->keystring = '';
                for ($i = 0; $i < $this->length; $i++) {
                    $this->keystring .= $this->allowed_symbols[ \mt_rand(0, strlen($this->allowed_symbols) - 1) ];
                }
                if (!\preg_match($this->key_string_forbidden_symbols, $this->keystring)) {
                    break;
                }
            }

            $current_font = $this->fonts[0];
            $font_metrics = $current_font['metrics'];
            $fontfile_height = $current_font['height'];
            $font = $current_font['resource'];

            $image_with_text_and_noise = \imagecreatetruecolor($this->width, $this->height);
            \imagealphablending($image_with_text_and_noise, true);

            \imagefilledrectangle($image_with_text_and_noise, 0, 0, $this->width - 1, $this->height - 1, 0xFFFFFF);

            // draw text
            $x = 1;
            $odd = \mt_rand(0, 1);
            if ($odd == 0) {
                $odd = -1;
            }

            for ($i = 0; $i < $this->length; $i++) {
                $m = $font_metrics[$this->keystring[$i]]; // метрики нужной буквы шрифта

                $jitter = (int) \round($this->fluctuation_amplitude / 3);
                $y = (int) ((($i % 2) * $this->fluctuation_amplitude - $this->fluctuation_amplitude / 2) * $odd
                    + \mt_rand(-$jitter, $jitter)
                    + ($this->height - $fontfile_height) / 2);

                if ($this->no_spaces) {
                    $shift = 0;
                    if ($i > 0) {
                        $shift = 10000;
                        for ($sy = 3; $sy < $fontfile_height - 10; $sy += 1) {
                            $sx_start = \max(0, $m['start'] - 1);
                            for ($sx = $sx_start; $sx < $m['end']; $sx += 1) {
                                $rgb = \imagecolorat($font, $sx, $sy);
                                $opacity = $rgb >> 24;
                                if ($opacity < 127) {
                                    $left = $sx - $m['start'] + $x;
                                    $py = $sy + $y;
                                    if ($py > $this->height) {
                                        break;
                                    }
                                    for ($px = \min($left, $this->width - 1); $px > $left - 200 && $px >= 0; $px -= 1) {
                                        $color = \imagecolorat($image_with_text_and_noise, $px, $py) & 0xff;
                                        if ($color + $opacity < 170) { // 170 - threshold
                                            if ($shift > $left - $px) {
                                                $shift = $left - $px;
                                            }
                                            break;
                                        }
                                    }
                                    break;
                                }
                            }
                        }
                        if ($shift == 10000) {
                            $shift = \mt_rand(4, 6);
                        }

                    }
                } else {
                    $shift = 1;
                }
                // копируем букву из ресурса шрифта на изображение
                \imagecopy(
                    $image_with_text_and_noise,
                    $font,
                    (int)($x - $shift), (int)$y,
                    (int)$m['start'], 1,
                    (int)($m['end'] - $m['start']),
                    $fontfile_height
                );
                $x += $m['end'] - $m['start'] - $shift;
            }
        } while ($x >= $this->width - 10); // while not fit in canvas

        $this->timing['copy_letters'] = \number_format(microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        if ($this->white_noise_density > 0) {
            $noise_count = (int) ((($this->height - 30) * $x) * $this->white_noise_density);
            for ($i = 0; $i < $noise_count; $i++) {
                \imagesetpixel($image_with_text_and_noise, \mt_rand(0, $x - 1), \mt_rand(10, $this->height - 15), 0xFFFFFF);
            }
        }

        $this->timing['white_noise'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        if ($this->black_noise_density > 0) {
            $noise_count = (int) ((($this->height - 30) * $x) * $this->black_noise_density);
            for ($i = 0; $i < $noise_count; $i++) {
                \imagesetpixel($image_with_text_and_noise, \mt_rand(0, $x - 1), \mt_rand(10, $this->height - 15), 0x000000);
            }
        }
        $this->timing['black_noise'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        $center = $x / 2;

        // create final image

        $image = \imagecreatetruecolor($this->width, $this->height + ($this->show_credits ? 12 : 0));
        $foreground = \imagecolorallocate($image, $this->foreground_color[0], $this->foreground_color[1], $this->foreground_color[2]);
        $background = \imagecolorallocate($image, $this->background_color[0], $this->background_color[1], $this->background_color[2]);
        \imagefilledrectangle($image, 0, 0, $this->width - 1, $this->height - 1, $background);

        $this->timing['image2_ready'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        // credits. To remove, see configuration file
        if ($this->show_credits) {
            \imagefilledrectangle($image, 0, $this->height, $this->width - 1, $this->height + 12, $foreground);
            $credits = empty($this->credits) ? ($_SERVER['HTTP_HOST'] ?? 'captcha') : $this->credits;
            $credits_x = (int) \round($this->width / 2 - \imagefontwidth(2) * \strlen($credits) / 2);
            \imagestring($image, 2, $credits_x, $this->height - 2, $credits, $background);
        }

        $this->timing['credits'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        //wave distortion
        $this->timing['before_distortion'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        if ($this->use_distortion) {
            // periods
            $period_rand1 = \mt_rand(750000, 1200000) / 10000000;
            $period_rand2 = \mt_rand(750000, 1200000) / 10000000;
            $period_rand3 = \mt_rand(750000, 1200000) / 10000000;
            $period_rand4 = \mt_rand(750000, 1200000) / 10000000;

            // phases
            $phase_rand5 = \mt_rand(0, 31415926) / 10000000;
            $phase_rand6 = \mt_rand(0, 31415926) / 10000000;
            $phase_rand7 = \mt_rand(0, 31415926) / 10000000;
            $phase_rand8 = \mt_rand(0, 31415926) / 10000000;

            // amplitudes
            $amplitude_rand9 = \mt_rand(330, 420) / 110;
            $ampliture_rand10 = \mt_rand(330, 450) / 100;

            $width = $this->width;
            $height = $this->height;
            $foreground = $this->foreground_color;
            $background = $this->background_color;

            // Preload source brightness into a flat array to avoid per-pixel GD calls.
            $source = [];
            for ($source_y = 0; $source_y < $height; $source_y++) {
                $row_offset = $source_y * $width;
                for ($source_x = 0; $source_x < $width; $source_x++) {
                    $source[$row_offset + $source_x] = \imagecolorat($image_with_text_and_noise, $source_x, $source_y) & 0xFF;
                }
            }

            // Precompute trigonometric terms by axis: O(width + height) sin() calls instead of O(width * height) * 4.
            $sin_x1 = [];
            $sin_x2 = [];
            $sin_y1 = [];
            $sin_y2 = [];
            $center_shift = -$width / 2 + $center + 1;
            for ($px = 0; $px < $width; $px++) {
                $sin_x1[$px] = \sin($px * $period_rand1 + $phase_rand5) * $amplitude_rand9 + $center_shift;
                $sin_x2[$px] = \sin($px * $period_rand2 + $phase_rand7) * $ampliture_rand10;
            }
            for ($py = 0; $py < $height; $py++) {
                $sin_y1[$py] = \sin($py * $period_rand3 + $phase_rand6) * $amplitude_rand9;
                $sin_y2[$py] = \sin($py * $period_rand4 + $phase_rand8) * $ampliture_rand10;
            }

            $width_m1 = $width - 1;
            $height_m1 = $height - 1;

            for ($x = 0; $x < $width; $x++) {
                $sx_base = $x + $sin_x1[$x];
                $sy_base = $sin_x2[$x];
                for ($y = 0; $y < $height; $y++) {
                    $sx = $sx_base + $sin_y1[$y];
                    $sy = $y + $sy_base + $sin_y2[$y];

                    if ($sx < 0 || $sy < 0 || $sx >= $width_m1 || $sy >= $height_m1) {
                        continue;
                    }

                    $ix = (int) $sx;
                    $iy = (int) $sy;
                    $idx = $iy * $width + $ix;
                    $color = $source[$idx];
                    $color_x = $source[$idx + 1];
                    $color_y = $source[$idx + $width];
                    $color_xy = $source[$idx + $width + 1];

                    if ($color == 255 && $color_x == 255 && $color_y == 255 && $color_xy == 255) {
                        continue;
                    }

                    if ($color == 0 && $color_x == 0 && $color_y == 0 && $color_xy == 0) {
                        $newred = $foreground[0];
                        $newgreen = $foreground[1];
                        $newblue = $foreground[2];
                    } else {
                        $frsx = $sx - $ix;
                        $frsy = $sy - $iy;
                        $frsx1 = 1 - $frsx;
                        $frsy1 = 1 - $frsy;

                        $newcolor = (
                            $color * $frsx1 * $frsy1 +
                            $color_x * $frsx * $frsy1 +
                            $color_y * $frsx1 * $frsy +
                            $color_xy * $frsx * $frsy);

                        if ($newcolor > 255) {
                            $newcolor = 255;
                        }
                        $newcolor = $newcolor / 255;
                        $newcolor0 = 1 - $newcolor;

                        $newred = $newcolor0 * $foreground[0] + $newcolor * $background[0];
                        $newgreen = $newcolor0 * $foreground[1] + $newcolor * $background[1];
                        $newblue = $newcolor0 * $foreground[2] + $newcolor * $background[2];
                    }

                    // Truecolor image: colors are packed 0xRRGGBB integers, no imagecolorallocate() needed.
                    \imagesetpixel(
                        $image,
                        $x, $y,
                        (((int) $newred) << 16) | (((int) $newgreen) << 8) | ((int) $newblue)
                    );
                }
            }
        } else {
            \imagecopy($image, $image_with_text_and_noise, 0, 0, 0, 0, $this->width, $this->height);
        }

        $this->timing['after_distortion'] = \number_format(\microtime(true) - $this->timing['current'], 5);
        $this->timing['current'] = \microtime(true);

        $this->image_resource = $image;
    }

    /**
     * Display captcha
     *
     * @param null $type
     * @param null $file
     * @return void
     */
    public function display($type = null, $file = null):void
    {
        $image = $this->getImageResource();

        \header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        \header('Cache-Control: no-store, no-cache, must-revalidate');
        \header('Cache-Control: post-check=0, pre-check=0', false);
        \header('Pragma: no-cache');

        $outType = !is_null($type) ? $type : $this->imageType;

        switch ($outType) {
            case 'gif': {
                if (is_null($file)) {
                    \header("Content-Type: image/gif");
                }
                \imagegif($image, $file);
                break;
            }
            case 'png': {
                if (is_null($file)) {
                    \header("Content-Type: image/x-png");
                }
                \imagepng($image, $file, $this->png_quality);
                break;
            }
            case 'webp': {
                if (is_null($file)) {
                    \header("Content-Type: image/webp");
                }
                \imagewebp($image, $file);
            }
            default: {
                if (is_null($file)) {
                    \header("Content-Type: image/jpeg");
                }
                \imagejpeg($image, $file, $this->jpeg_quality);
                break;
            }
        }
    }

    //

    /**
     * returns keystring
     *
     * @return string
     */
    public function getKeyString():string
    {
        return $this->keystring;
    }

    /**
     * @return false|\GdImage|resource
     */
    public function &getImageResource()
    {
        return $this->image_resource;
    }

    /**
     * @param $value
     * @param $min
     * @param $max
     * @return mixed
     */
    private static function toRange($value, $min, $max)
    {
        return \max($min, \min($value, $max));
    }

    /**
     * Загружает один случайно выбранный шрифт (капча всё равно использует только один)
     *
     * @return void
     */
    private function loadRandomFont(): void
    {
        $available_font_files = \glob(__DIR__ . '/' . $this->fontsdir . '/*.png');
        $font_file = $available_font_files[\mt_rand(0, \count($available_font_files) - 1)];

        if (isset(self::$font_cache[$font_file])) {
            $this->fonts[0] = self::$font_cache[$font_file];
            $this->fonts_count = 1;
            return;
        }

        $font = \imagecreatefrompng($font_file);
        \imagealphablending($font, true);

        $fontfile_width = \imagesx($font);
        $fontfile_height = \imagesy($font) - 1;

        $font_metrics = [];
        $symbol = 0;
        $reading_symbol = false;

        $alphabet_length = \strlen($this->alphabet);

        for ($i = 0; $i < $fontfile_width && $symbol < $alphabet_length; $i++) {
            $transparent = (\imagecolorat($font, $i, 0) >> 24) == 127;

            if (!$reading_symbol && !$transparent) {
                $font_metrics[$this->alphabet[$symbol]] = array('start' => $i);
                $reading_symbol = true;
                continue;
            }

            if ($reading_symbol && $transparent) {
                $font_metrics[$this->alphabet[$symbol]]['end'] = $i;
                $reading_symbol = false;
                $symbol++;
                continue;
            }
        }

        $loaded_font = [
            'resource'      =>  $font,
            'width'         =>  $fontfile_width,
            'height'        =>  $fontfile_height,
            'metrics'       =>  $font_metrics
        ];

        self::$font_cache[$font_file] = $loaded_font;
        $this->fonts[0] = $loaded_font;
        $this->fonts_count = 1;
    }
}

# -eof- #

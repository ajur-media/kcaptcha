# AJUR.KCaptcha

Генератор капчи (изображение + код). Поддерживаются форматы JPEG, PNG, GIF и WebP.

Требования: PHP 8.2+ и расширение GD (`ext-gd`).

## Установка

```bash
composer require ajur-media/kcaptcha
```

## Использование

```php
use AJUR\Template\KCaptcha;

session_start();

$captcha = new KCaptcha([
    'width' => 120,
    'height' => 60,
    'fluctuation_amplitude' => 4,
    'no_spaces' => false,
    'show_credits' => false,
    'length' => random_int(4, 6),
    'use_distortion' => true,
    'white_noise_density' => 1 / 8,
    'black_noise_density' => 1 / 30,
]);

$_SESSION['captcha_keystring'] = $captcha->getKeyString();
$captcha->display();            // отправляет заголовки и изображение в браузер
// $captcha->display('png', '/tmp/captcha.png'); // или сохранить в файл
```

Интерфейс:

- `getKeyString(): string` — сгенерированный код;
- `display($type = null, $file = null): void` — выводит изображение в ответ или пишет в файл;
- `getImageResource()` — ресурс `GdImage` готового изображения.

Тип вывода задаётся вторым вариантом: `'jpeg'`, `'png'`, `'gif'`, `'webp'` или конфигом `imageType`. По умолчанию — JPEG.

## Опции конфигурации

- `length` — количество символов капчи (1–12, по умолчанию случайно 5–7; ограничивается шириной изображения)
- `width` — ширина картинки в пикселях (160, допустимо 60–2000)
- `height` — высота картинки в пикселях (80, допустимо 30–1000)
- `fluctuation_amplitude` — амплитуда вертикальной флуктуации символов, в пикс. (8)
- `use_distortion` — использовать дисторшен (true)
- `white_noise_density` — плотность белого шума, 0 — выключено (1/6)
- `black_noise_density` — плотность черного шума, 0 — выключено (1/30)
- `no_spaces` — повысить силу капчи, убрав пробелы между символами (true)
- `foreground_color` — цвет текста, массив RGB `[r, g, b]`
- `background_color` — цвет фона, массив RGB `[r, g, b]`
- `jpeg_quality` — качество JPEG, 1–100 (90)
- `png_quality` — сжатие PNG, -1–9 (-1)
- `imageType` — формат по умолчанию: `jpeg`, `png`, `gif`, `webp`
- `show_credits` — показать строчку копирайтов (false)
- `credits` — текст на строчке копирайтов (по умолчанию `$_SERVER['HTTP_HOST']`)

## Тесты

```bash
make test
# или
php tests/run.php
```

## Лицензия

MIT, см. `LICENSE`.

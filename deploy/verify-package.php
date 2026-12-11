<?php

// Read-only archive audit; run after every package build.
$path = $argv[1] ?? '';
$zip = new ZipArchive;
if ($zip->open($path) !== true) {
    fwrite(STDERR, "Cannot open package.\n"); exit(1);
}
$root = 'pan-india-hostinger/';
$required = [
    'app/artisan', 'app/vendor/autoload.php', 'app/vendor/laravel/framework/src/Illuminate/Foundation/Application.php',
    'app/deploy/create-admin.php', 'app/deploy/check-production.php', 'app/deploy/production.env.template', 'app/database/migrations/2026_12_08_000006_create_weight_disputes.php',
    'public_html/index.php', 'public_html/.htaccess', 'public_html/build/manifest.json', 'public_html/ui/icons.svg',
    'public_html/ui/dm-sans-OFL.txt', 'public_html/ui/lucide-LICENSE.txt',
];
foreach ($required as $name) {
    if ($zip->locateName($root.$name) === false) { fwrite(STDERR, "Missing: $name\n"); exit(1); }
}
$forbidden = [
    '~(^|/)\.env(?:\.|$)~', '~(^|/)\.git(?:/|$)~', '~(^|/)node_modules(?:/|$)~', '~(^|/)tests(?:/|$)~',
    '~(^|/)database/(?:seeders|factories)(?:/|$)~', '~(^|/)storage/(?:app/private|app/kyc|logs)/[^/]+$~',
    '~(^|/)vendor/(?:phpunit|pestphp|fakerphp|mockery|nunomaduro/collision|laravel/pail|laravel/pint|laravel/sail)(?:/|$)~',
    '~(^|/)auth\.json$~', '~(^|/)\.phpunit~',
];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if (! str_starts_with($name, $root) || str_contains($name, '../')) { fwrite(STDERR, "Unsafe path: $name\n"); exit(1); }
    foreach ($forbidden as $pattern) {
        if (preg_match($pattern, $name)) { fwrite(STDERR, "Forbidden entry: $name\n"); exit(1); }
    }
}
$template = $zip->getFromName($root.'app/deploy/production.env.template');
foreach (['APP_ENV=production', 'APP_DEBUG=false', 'RAZORPAY_MODE=test', 'RAZORPAY_LIVE_ENABLED=false', 'DELHIVERY_MUTATIONS_ENABLED=false'] as $flag) {
    if (! str_contains($template, $flag)) { fwrite(STDERR, "Missing safe flag: $flag\n"); exit(1); }
}
$index = $zip->getFromName($root.'public_html/index.php');
if (! str_contains($index, "__DIR__.'/../app/vendor/autoload.php'")) { fwrite(STDERR, "Public entry path mismatch.\n"); exit(1); }
$zip->close();
echo "PASS: production package entries and safety flags verified.\n";

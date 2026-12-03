<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copies Koma's brand (design/tokens.json in the koma repository) into resources/brand/tokens.json,
 * which config/native-ui.php turns into the app's theme. Commit the copy afterwards.
 *
 *     KOMA_DIR=~/Herd/koma php artisan koma:brand
 */
class SyncBrand extends Command
{
    protected $signature = 'koma:brand {--from= : The koma checkout (defaults to KOMA_DIR, then ../koma)}';

    protected $description = "Copy Koma's design tokens from the koma repository into this app";

    public function handle(): int
    {
        $dir = $this->option('from') ?: (getenv('KOMA_DIR') ?: base_path('../koma'));
        $source = rtrim((string) $dir, '/').'/design/tokens.json';

        if (! is_file($source)) {
            $this->error("No design/tokens.json in {$dir}. Pass --from=/path/to/koma or set KOMA_DIR.");

            return self::FAILURE;
        }

        $tokens = json_decode((string) file_get_contents($source), true);

        if (! is_array($tokens) || ! isset($tokens['dark'], $tokens['light'], $tokens['base'], $tokens['webOnly'])) {
            $this->error("{$source} isn't Koma's tokens file: it needs dark, light, base and webOnly.");

            return self::FAILURE;
        }

        $target = resource_path('brand/tokens.json');
        @mkdir(dirname($target), 0755, true);
        $before = is_file($target) ? (string) file_get_contents($target) : null;
        file_put_contents($target, json_encode($tokens, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->info($before === (string) file_get_contents($target) ? 'The brand is already up to date.' : 'Copied the brand to resources/brand/tokens.json. Run the tests, then commit it.');

        return self::SUCCESS;
    }
}

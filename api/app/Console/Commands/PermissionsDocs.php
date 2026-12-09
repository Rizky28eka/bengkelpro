<?php

namespace App\Console\Commands;

use App\Support\Permissions;
use Illuminate\Console\Command;

class PermissionsDocs extends Command
{
    protected $signature = 'permissions:docs';

    protected $description = 'Memperbarui tabel matriks izin di docs/peran.md dari kode';

    public const START = '<!-- matriks:mulai -->';

    public const END = '<!-- matriks:selesai -->';

    public static function docPath(): string
    {
        return base_path('../docs/peran.md');
    }

    public static function render(string $doc): string
    {
        $pattern = '/'.preg_quote(self::START, '/').'.*?'.preg_quote(self::END, '/').'/s';

        return (string) preg_replace_callback(
            $pattern,
            fn () => self::START."\n".Permissions::markdownTable().self::END,
            $doc,
        );
    }

    public function handle(): int
    {
        $path = self::docPath();
        file_put_contents($path, self::render((string) file_get_contents($path)));
        $this->info('docs/peran.md diperbarui.');

        return self::SUCCESS;
    }
}

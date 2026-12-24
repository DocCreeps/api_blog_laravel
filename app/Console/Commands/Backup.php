<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class Backup extends Command
{
    protected $signature = 'app:backup {--keep=14 : Jours de conservation}';

    protected $description = 'Sauvegarde la base et les fichiers publics';

    public function handle(): int
    {
        $directory = storage_path('backups');
        File::ensureDirectoryExists($directory, 0700);
        $stamp = now()->format('Y-m-d_His');
        $db = config('database.connections.'.config('database.default'));

        if ($db['driver'] === 'sqlite') {
            DB::statement('VACUUM INTO '.DB::getPdo()->quote("{$directory}/db_{$stamp}.sqlite"));
        } else {
            $pg = $db['driver'] === 'pgsql';
            $file = "{$directory}/db_{$stamp}.sql";
            $command = $pg
                ? ['pg_dump', '-h', $db['host'], '-p', (string) $db['port'], '-U', $db['username'], '-f', $file, $db['database']]
                : ['mysqldump', '--single-transaction', '-h', $db['host'], '-P', (string) $db['port'], '-u', $db['username'], '--result-file='.$file, $db['database']];

            // Mot de passe passé par l'environnement, pas en argument
            $result = Process::env([$pg ? 'PGPASSWORD' : 'MYSQL_PWD' => (string) $db['password']])->timeout(600)->run($command);

            if ($result->failed()) {
                File::delete($file);
                report(new \RuntimeException('Sauvegarde échouée : '.$result->errorOutput()));
                $this->error($result->errorOutput());

                return self::FAILURE;
            }
        }

        $this->zipFiles(storage_path('app/public'), "{$directory}/files_{$stamp}.zip");

        foreach (File::files($directory) as $file) {
            if ($file->getMTime() < now()->subDays((int) $this->option('keep'))->getTimestamp()) {
                File::delete($file->getPathname());
            }
        }

        $this->info("Sauvegarde créée dans {$directory}");

        return self::SUCCESS;
    }

    private function zipFiles(string $source, string $destination): void
    {
        if (! class_exists(ZipArchive::class) || ! is_dir($source)) {
            $this->warn('Fichiers non sauvegardés (extension zip ou dossier absent).');

            return;
        }

        $zip = new ZipArchive;
        $zip->open($destination, ZipArchive::CREATE);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($source) + 1));
        }
        $zip->close();
    }
}

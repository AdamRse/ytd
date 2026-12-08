<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('ytd:password {--show : Affiche seulement le hash sans modifier .env}')]
#[Description('Définit le mot de passe partagé (YTD_PASSWORD_HASH dans .env)')]
final class SetPasswordCommand extends Command
{
    private const int MIN_LENGTH = 8;

    public function handle(): int
    {
        $password = (string) $this->secret(__('ytd.password_command.ask'));

        if (mb_strlen($password) < self::MIN_LENGTH) {
            $this->error(__('ytd.password_command.too_short', ['min' => self::MIN_LENGTH]));

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret(__('ytd.password_command.confirm'))) {
            $this->error(__('ytd.password_command.mismatch'));

            return self::FAILURE;
        }

        $hash = Hash::make($password);

        if ($this->option('show')) {
            $this->line($hash);

            return self::SUCCESS;
        }

        return $this->writeToEnv($hash);
    }

    private function writeToEnv(string $hash): int
    {
        $path = $this->laravel->environmentFilePath();

        if (! is_file($path)) {
            $this->error(__('ytd.password_command.no_env', ['path' => $path]));

            return self::FAILURE;
        }

        // Guillemets simples : le hash contient des « $ » qui seraient interprétés sinon.
        $line = "YTD_PASSWORD_HASH='{$hash}'";
        $content = (string) file_get_contents($path);

        $content = preg_match('/^YTD_PASSWORD_HASH=.*$/m', $content)
            ? (string) preg_replace_callback('/^YTD_PASSWORD_HASH=.*$/m', fn (): string => $line, $content, 1)
            : rtrim($content, "\n")."\n{$line}\n";

        file_put_contents($path, $content);

        $this->info(__('ytd.password_command.written', ['path' => $path]));

        return self::SUCCESS;
    }
}

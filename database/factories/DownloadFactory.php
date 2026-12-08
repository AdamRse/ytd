<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Download>
 */
final class DownloadFactory extends Factory
{
    protected $model = Download::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sourceId = fake()->regexify('[A-Za-z0-9_-]{11}');
        $options = ['container' => 'mp4', 'height' => 'best', 'mode' => 'video'];

        return [
            'url' => 'https://www.youtube.com/watch?v='.$sourceId,
            'extractor' => 'Youtube',
            'source_id' => $sourceId,
            'title' => fake()->sentence(4),
            'options' => $options,
            'cache_key' => sha1('Youtube:'.$sourceId.':'.json_encode($options)),
            'status' => DownloadStatus::Queued,
        ];
    }

    public function running(): self
    {
        return $this->state(['status' => DownloadStatus::Running, 'progress' => 42.0]);
    }

    public function done(?int $size = 1024): self
    {
        return $this->state(fn (array $attributes) => [
            'status' => DownloadStatus::Done,
            'progress' => 100.0,
            'file_path' => strtolower((string) fake()->uuid()).'.mp4',
            'file_name' => $attributes['title'].'.mp4',
            'size' => $size,
            'finished_at' => now(),
        ]);
    }

    public function failed(string $error = 'Erreur'): self
    {
        return $this->state(['status' => DownloadStatus::Failed, 'error' => $error, 'finished_at' => now()]);
    }
}

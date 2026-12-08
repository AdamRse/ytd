<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

// Résultat d'un probe (`yt-dlp -J`), réduit aux champs utiles (SPEC §Probe).
final readonly class ProbeResult
{
    /**
     * Formats : size = filesize ?? filesize_approx (octets) ; video/audio = présence de la piste.
     *
     * @param  list<int>  $heights  hauteurs vidéo distinctes, ordre décroissant
     * @param  list<array{id: string, height: int|null, video: bool, audio: bool, size: int|null}>  $formats
     */
    public function __construct(
        public string $extractor,
        public string $id,
        public string $title,
        public ?string $thumbnail,
        public ?int $duration,
        public string $webpageUrl,
        public bool $isYoutube,
        public array $heights,
        public array $formats,
    ) {}

    /**
     * @param  array<string, mixed>  $json  sortie décodée de `yt-dlp -J`
     */
    public static function fromArray(array $json): self
    {
        $formats = is_array($json['formats'] ?? null) ? $json['formats'] : [];
        $extractor = (string) ($json['extractor_key'] ?? '');

        return new self(
            extractor: $extractor,
            id: (string) ($json['id'] ?? ''),
            title: (string) ($json['title'] ?? ''),
            thumbnail: isset($json['thumbnail']) ? (string) $json['thumbnail'] : null,
            duration: is_numeric($json['duration'] ?? null) ? (int) round((float) $json['duration']) : null,
            webpageUrl: (string) ($json['webpage_url'] ?? ''),
            isYoutube: $extractor === 'Youtube',
            heights: self::heights($formats),
            formats: self::formats($formats),
        );
    }

    /**
     * @param  array<int, mixed>  $formats
     * @return list<int>
     */
    private static function heights(array $formats): array
    {
        $heights = [];

        foreach ($formats as $format) {
            // vcodec 'none' : piste audio seule ou storyboard (qui a pourtant une hauteur).
            if (! is_array($format) || ($format['vcodec'] ?? null) === 'none') {
                continue;
            }

            $height = $format['height'] ?? null;

            if (is_int($height) && $height > 0) {
                $heights[$height] = $height;
            }
        }

        rsort($heights);

        return array_values($heights);
    }

    /**
     * @param  array<int, mixed>  $formats
     * @return list<array{id: string, height: int|null, video: bool, audio: bool, size: int|null}>
     */
    private static function formats(array $formats): array
    {
        $result = [];

        foreach ($formats as $format) {
            if (! is_array($format) || ! isset($format['format_id'])) {
                continue;
            }

            $height = is_int($format['height'] ?? null) && $format['height'] > 0 ? $format['height'] : null;
            $size = $format['filesize'] ?? $format['filesize_approx'] ?? null;

            $result[] = [
                'id' => (string) $format['format_id'],
                'height' => $height,
                // Même règle que heights() : vcodec absent mais hauteur connue → vidéo.
                'video' => $height !== null && ($format['vcodec'] ?? null) !== 'none',
                // acodec absent → inconnu, supposé présent.
                'audio' => ($format['acodec'] ?? null) !== 'none',
                'size' => is_numeric($size) ? (int) $size : null,
            ];
        }

        return $result;
    }
}

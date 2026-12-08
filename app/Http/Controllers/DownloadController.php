<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DownloadStatus;
use App\Http\Requests\DownloadOptionsRequest;
use App\Jobs\DownloadJob;
use App\Models\Download;
use App\Services\Downloads\CacheKey;
use App\Services\Downloads\DownloadLookup;
use App\Services\Downloads\StorageManager;
use App\Services\YtDlp\ProbeResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

// Démarrage, annulation et récupération d'un téléchargement (SPEC §Routes, §Cache, §Storage).
final class DownloadController extends Controller
{
    public function store(DownloadOptionsRequest $request, DownloadLookup $lookup, StorageManager $storage): JsonResponse
    {
        /** @var ProbeResult $probe validé par la requête */
        $probe = $request->probe();
        $options = $request->canonicalOptions();

        if ($storage->exceedsFileMax($probe, $options)) {
            throw ValidationException::withMessages([
                'options' => __('ytd.errors.too_large', ['max' => config('ytd.file_max_mb')]),
            ]);
        }

        $key = CacheKey::for($probe, $options);

        // Verrou par clé : un double clic ne lance pas deux jobs identiques.
        [$download, $created] = Cache::lock('ytd-start:'.$key, 10)->block(5, function () use ($lookup, $key, $probe, $options) {
            $existing = $lookup->reusable($key);

            if ($existing !== null) {
                return [$existing, false];
            }

            return [Download::create([
                'url' => $probe->webpageUrl,
                'extractor' => $probe->extractor,
                'source_id' => $probe->id,
                'title' => $probe->title,
                'options' => $options,
                'cache_key' => $key,
                'status' => DownloadStatus::Queued,
            ]), true];
        });

        if ($created) {
            DownloadJob::dispatch($download, $probe);
        }

        return response()->json(
            ['id' => $download->id, 'status' => $download->status->value],
            $created ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    public function cancel(Download $download): JsonResponse
    {
        // En file : annulé tout de suite (le job ignore les lignes qui ne sont plus « queued »).
        $cancelled = Download::query()->whereKey($download->id)
            ->where('status', DownloadStatus::Queued)
            ->update(['status' => DownloadStatus::Cancelled, 'cancel_requested' => true, 'finished_at' => now(), 'updated_at' => now()]);

        if ($cancelled === 0) {
            // En cours : le job s'arrête au prochain tour de boucle.
            Download::query()->whereKey($download->id)
                ->whereIn('status', DownloadStatus::active())
                ->update(['cancel_requested' => true, 'updated_at' => now()]);
        }

        $download->refresh();

        return response()->json(['id' => $download->id, 'status' => $download->status->value]);
    }

    public function file(Download $download): BinaryFileResponse
    {
        abort_unless($download->status === DownloadStatus::Done && $download->fileExists(), Response::HTTP_GONE, __('ytd.errors.expired'));

        $path = (string) $download->absolutePath();
        $download->served_at = now();

        // Éphémère : servi une seule fois, supprimé après l'envoi.
        if ($download->ephemeral) {
            $download->file_path = null;
        }

        $download->save();

        return response()
            ->download($path, $download->file_name)
            ->deleteFileAfterSend($download->ephemeral);
    }
}

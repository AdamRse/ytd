<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProbeRequest;
use App\Services\YtDlp\ProbeStore;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

// POST /probe : analyse un lien et renvoie un token pour démarrer le téléchargement (SPEC §Probe).
final class ProbeController extends Controller
{
    public function __invoke(ProbeRequest $request, YtDlpContract $ytDlp, ProbeStore $store): JsonResponse
    {
        try {
            $probe = $ytDlp->probe((string) $request->normalizedUrl());
        } catch (YtDlpException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        return response()->json([
            'token' => $store->put($probe),
            'title' => $probe->title,
            'thumbnail' => $probe->thumbnail,
            'duration' => $probe->duration,
            'isYoutube' => $probe->isYoutube,
            'heights' => $probe->heights,
        ]);
    }
}

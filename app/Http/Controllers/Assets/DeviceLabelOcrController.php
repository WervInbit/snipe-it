<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\DeviceLabelOcrException;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\IdentifierDuplicateService;
use App\Services\Identifiers\IdentifierResolver;
use App\Services\Ocr\DeviceLabelCandidateExtractor;
use App\Services\Ocr\DeviceLabelCatalogueMatcher;
use App\Services\Ocr\DeviceLabelOcrClient;
use App\Services\Ocr\DeviceLabelOcrReports;
use App\Services\SafeRasterImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeviceLabelOcrController extends Controller
{
    public function store(
        Request $request,
        SafeRasterImageService $images,
        DeviceLabelOcrClient $ocr,
        DeviceLabelCandidateExtractor $extractor,
        DeviceLabelCatalogueMatcher $catalogue,
        IdentifierResolver $resolver
    ): JsonResponse {
        abort_unless(config('device_label_ocr.enabled'), 404);
        Gate::authorize('create', Asset::class);

        try {
            $validated = $request->validate([
                'image' => ['required', 'file', 'max:5120'],
            ]);
            $prepared = $images->prepare($validated['image'], 'image');
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => trans('device_label_ocr.upload_failed'),
                'errors' => $exception->errors(),
            ], 422);
        }

        try {
            $recognized = $ocr->recognize(
                $prepared['contents'],
                $prepared['mime'],
                $prepared['extension']
            );
        } catch (DeviceLabelOcrException) {
            return response()->json([
                'message' => trans('device_label_ocr.service_unavailable'),
            ], 503);
        }

        $candidates = $extractor->extract($recognized['lines'], $recognized['image']['rotation'] ?? 0);
        $links = $resolver->existingSerialLinks(array_column($candidates['serial_candidates'], 'value'));
        foreach ($candidates['serial_candidates'] as $index => $candidate) {
            $key = IdentifierDuplicateService::normalize($candidate['value']);
            if (isset($links[$key])) {
                $candidates['serial_candidates'][$index]['existing_url'] = $links[$key];
            }
        }
        $candidates['product_candidates'] = $catalogue->match(
            $recognized['lines'],
            $candidates['product_label_candidates']
        );
        unset($candidates['product_label_candidates']);

        $result = [
            ...$candidates,
            // Every line found, with its box on the photo, so the operator can
            // take text that wasn't recognised as an identifier.
            'lines' => array_map(fn (array $line): array => [
                'text' => $line['text'],
                'confidence' => $line['confidence'],
                'box' => $line['box'],
            ], $recognized['lines']),
            'image' => $recognized['image'],
            'service_duration_ms' => $recognized['duration_ms'],
        ];
        if (DeviceLabelOcrReports::enabled()) {
            $result['debug_scan'] = DeviceLabelOcrReports::seal(
                $result,
                $prepared['contents'],
                (int) $request->user()->id
            );
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, SafeRasterImageService $images): JsonResponse
    {
        abort_unless(DeviceLabelOcrReports::enabled(), 404);
        Gate::authorize('create', Asset::class);
        $input = $request->validate([
            'image' => ['required', 'file', 'max:5120'],
            'scan' => ['required', 'string', 'max:2097152'],
            'serial' => ['nullable', 'string', 'max:255'],
            'product' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $image = $images->prepare($input['image'], 'image');
        $report = DeviceLabelOcrReports::save(
            $input['scan'],
            $image,
            (int) $request->user()->id,
            [
                'serial' => $input['serial'] ?? null,
                'product' => $input['product'] ?? null,
                'note' => $input['note'] ?? null,
            ]
        );

        return response()->json(['reference' => $report], 201)->header('Cache-Control', 'private, no-store');
    }
}

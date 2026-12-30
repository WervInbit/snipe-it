<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\DeviceLabelOcrException;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\IdentifierDuplicateService;
use App\Services\Identifiers\IdentifierResolver;
use App\Services\Ocr\DeviceLabelCandidateExtractor;
use App\Services\Ocr\DeviceLabelCatalogueMatcher;
use App\Services\Ocr\DeviceLabelCodes;
use App\Services\Ocr\DeviceLabelDoubtMarker;
use App\Services\Ocr\DeviceLabelOcrClient;
use App\Services\Ocr\DeviceLabelOcrPhotos;
use App\Services\Ocr\DeviceLabelSerialLengthCheck;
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
        IdentifierResolver $resolver,
        DeviceLabelDoubtMarker $doubt,
        DeviceLabelSerialLengthCheck $serialLength,
        DeviceLabelCodes $codes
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
        // A code on the label goes before the text next to it. What is left in
        // doubt is offered in both readings.
        $candidates['serial_candidates'] = $doubt->withSecondReadings(
            $codes->serials($candidates['serial_candidates'], $recognized['codes'])
        );
        $links = $resolver->existingSerialLinks(array_column($candidates['serial_candidates'], 'value'));
        foreach ($candidates['serial_candidates'] as $index => $candidate) {
            $key = IdentifierDuplicateService::normalize($candidate['value']);
            if (isset($links[$key])) {
                $candidates['serial_candidates'][$index]['existing_url'] = $links[$key];
            }
        }
        $candidates['product_candidates'] = $catalogue->match(
            $recognized['lines'],
            [...$codes->products($recognized['codes']), ...$candidates['product_label_candidates']]
        );
        unset($candidates['product_label_candidates']);
        // Say which serials and product codes were hard to read, and which
        // serials differ in length from those of the matched model's devices.
        $candidates['product_candidates'] = $doubt->mark($candidates['product_candidates']);
        $modelIds = array_column(array_merge(...array_column($candidates['product_candidates'], 'matches')), 'model_id');
        $candidates['serial_candidates'] = $serialLength->mark(
            $doubt->mark($candidates['serial_candidates']),
            $serialLength->usualLength($modelIds)
        );
        foreach (['serial_candidates', 'product_candidates', 'imei_candidates', 'eid_candidates'] as $kind) {
            $candidates[$kind] = array_map(
                fn (array $candidate): array => array_diff_key($candidate, ['characters' => true]),
                $candidates[$kind]
            );
        }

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

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function share(Request $request, SafeRasterImageService $images): JsonResponse
    {
        abort_unless(DeviceLabelOcrPhotos::enabled(), 404);
        Gate::authorize('create', Asset::class);
        try {
            $input = $request->validate(['image' => ['required', 'file', 'max:5120']]);
            $image = $images->prepare($input['image'], 'image');
        } catch (ValidationException $exception) {
            return response()->json(['errors' => $exception->errors()], 422);
        }
        DeviceLabelOcrPhotos::share($image, (int) $request->user()->id);

        return response()->json(['shared' => true])->header('Cache-Control', 'private, no-store');
    }
}

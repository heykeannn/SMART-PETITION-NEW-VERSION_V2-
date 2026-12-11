<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\MayaSandboxGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class MayaSandboxController extends Controller
{
    public function create(Request $request, MayaSandboxGateway $gateway): JsonResponse
    {
        $input = $request->validate([
            'student_id' => ['required', 'integer', 'min:1'],
            'assessment_id' => ['required', 'integer', 'min:1'],
            'group_id' => ['required', 'integer', 'min:1'],
            'petition_id' => ['required', 'integer', 'min:1'],
            'assessment_revision' => ['required', 'integer', 'min:1'],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'currency' => ['required', 'in:PHP'],
        ]);

        try {
            return response()->json($gateway->createCheckout($input), 201);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }

    public function show(Request $request, MayaSandboxGateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'min:1'],
            'assessment_id' => ['required', 'integer', 'min:1'],
        ]);
        $attempt = $gateway->findAttempt((int) $validated['student_id'], (int) $validated['assessment_id']);

        return $attempt ? response()->json($attempt) : response()->json(['message' => 'No Maya sandbox attempt found.'], 404);
    }

    public function showByReference(Request $request, string $reference, MayaSandboxGateway $gateway): JsonResponse
    {
        $validated = $request->validate(['student_id' => ['required', 'integer', 'min:1']]);
        $attempt = $gateway->findAttemptByReference($reference, (int) $validated['student_id']);

        return $attempt ? response()->json($attempt) : response()->json(['message' => 'Maya sandbox attempt not found.'], 404);
    }

    public function reconcile(Request $request, string $reference, MayaSandboxGateway $gateway): JsonResponse
    {
        $validated = $request->validate(['student_id' => ['required', 'integer', 'min:1']]);

        try {
            return response()->json($gateway->reconcile($reference, (int) $validated['student_id']));
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }
}

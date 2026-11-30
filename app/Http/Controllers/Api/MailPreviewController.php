<?php

namespace App\Http\Controllers\Api;

use App\Actions\PreviewMail;
use App\Http\Api\CurrentActor;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/documents/{id}/mail-preview – subject and text rendered as plain text; finalized: recipients, attachments, can_send. */
final class MailPreviewController extends Controller
{
    public function __invoke(Request $request, PreviewMail $preview): JsonResponse
    {
        $document = Document::query()->findOrFail((string) $request->route('id'));

        return response()->json($preview->handle(CurrentActor::from($request), $document));
    }
}

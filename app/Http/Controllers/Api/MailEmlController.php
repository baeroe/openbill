<?php

namespace App\Http\Controllers\Api;

use App\Actions\MailEml;
use App\Http\Api\CurrentActor;
use App\Http\Api\FileResponse;
use App\Http\Controllers\Controller;
use App\Models\SentMail;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** GET /api/mails/{id}/eml – the mail as sent (message/rfc822, SHA-256 checked; 409 no_eml without one). */
final class MailEmlController extends Controller
{
    public function __invoke(Request $request, MailEml $eml): Response
    {
        $mail = SentMail::query()->findOrFail((string) $request->route('id'));

        return FileResponse::download($eml->handle(CurrentActor::from($request), $mail));
    }
}

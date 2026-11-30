<?php

namespace App\Http\Controllers\Api;

use App\Actions\SendTestMail;
use App\ApiResource\MailResource;
use App\Http\Api\CurrentActor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/organization/test-mail – sends a test mail to the reply-to address right away (201 with the log row). */
final class TestMailController extends Controller
{
    public function __invoke(Request $request, SendTestMail $send): JsonResponse
    {
        $mail = $send->handle(CurrentActor::from($request));

        return response()->json(MailResource::fromModel($mail), 201);
    }
}

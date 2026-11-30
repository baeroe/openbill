<?php

namespace App\Support;

use App\Enums\TokenAbility;
use App\Models\PersonalAccessToken;
use InvalidArgumentException;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;

/**
 * Which token may use which endpoint. The session of the own UI (Sanctum TransientToken) may do everything.
 * A toolkit token (templates:write with template_id) reads and writes only its own template and renders only with it.
 * SESSION: only the own UI (user management), never a token.
 * MCP: only a token with the ability "mcp", never the session of the UI.
 * SEND: mailing documents – a token needs api:write and documents:send (MCP: mcp and documents:send, canSend()),
 * so no token with older abilities can suddenly write to customers.
 */
final class ApiAccess
{
    public const READ = 'read';

    public const WRITE = 'write';

    public const RENDER = 'render';

    public const TEMPLATE_READ = 'template-read';

    public const TEMPLATE_WRITE = 'template-write';

    public const MCP = 'mcp';

    public const SEND = 'send';

    /** Only the own UI (user management): no ability opens it, only the session. */
    public const SESSION = 'session';

    /** Abilities that open a rule on their own. */
    private const OPEN = [
        self::READ => ['api:read', 'api:write'],
        self::WRITE => ['api:write'],
        self::RENDER => ['api:read', 'api:write', 'templates:render'],
        self::TEMPLATE_READ => ['api:read', 'api:write'],
        self::TEMPLATE_WRITE => ['api:write'],
        self::MCP => ['mcp'],
        self::SESSION => [],
        self::SEND => [],
    ];

    public static function allows(?HasAbilities $token, string $rule, ?string $templateId = null): bool
    {
        if (! array_key_exists($rule, self::OPEN)) {
            throw new InvalidArgumentException("Unknown API access rule {$rule}.");
        }
        if ($token === null) {
            return false;
        }
        if ($token instanceof TransientToken) {
            // the own UI may use every API endpoint, but the MCP server answers tokens only (spec 6)
            return $rule !== self::MCP;
        }
        if ($rule === self::SEND) {
            return $token->can(TokenAbility::ApiWrite->value) && self::canSend($token);
        }
        foreach (self::OPEN[$rule] as $ability) {
            if ($token->can($ability)) {
                return true;
            }
        }

        return in_array($rule, [self::TEMPLATE_READ, self::TEMPLATE_WRITE], true)
            && $templateId !== null
            && $token instanceof PersonalAccessToken
            && $token->template_id === $templateId
            && $token->can(TokenAbility::TemplatesWrite->value);
    }

    /** The session of the UI, or a token with documents:send (REST also needs api:write, MCP mcp). */
    public static function canSend(?HasAbilities $token): bool
    {
        return $token instanceof TransientToken || ($token !== null && $token->can(TokenAbility::DocumentsSend->value));
    }

    /**
     * POST /api/render: a token bound to one template (toolkit) must name exactly that template as template_id –
     * without it, the document's or the fallback template would render, i.e. the output of foreign template sources.
     * Unbound tokens and the session may render with any template or none.
     */
    public static function rendersWith(?HasAbilities $token, ?string $templateId): bool
    {
        if (! $token instanceof PersonalAccessToken || $token->template_id === null || $token->can('api:read') || $token->can('api:write')) {
            return true;
        }

        return $token->template_id === $templateId;
    }
}

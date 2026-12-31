<?php

declare(strict_types=1);

namespace Survos\BakuBundle;

use Survos\Baku\Baku;
use Survos\BakuContracts\SessionId;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Two kinds of validation in one place:
 *
 * - request(): a request DTO from survos/baku-contracts against its #[Assert] attributes, before it goes to Baku
 *   (frame ranges, presets, sizes, absolute paths), plus the session name.
 * - scene(): the session's own health checks, scene.validate and optionally scene.lint over frames, flattened into
 *   one list of findings with a level, so a command, a page or an agent can show them the same way.
 */
final readonly class SceneCheck
{
    public function __construct(private Baku $baku, private ?ValidatorInterface $validator = null)
    {
    }

    /** @return list<string> problems, empty when the request may be sent */
    public function request(string $session, ?object $request = null): array
    {
        $out = SessionId::isValid($session) ? [] : [sprintf('"%s" is not a Baku session name (1-64 of [A-Za-z0-9._-]).', $session)];
        if (null !== $request && null !== $this->validator) {
            /** @var ConstraintViolationListInterface $violations */
            $violations = $this->validator->validate($request);
            foreach ($violations as $v) {
                $out[] = ('' === $v->getPropertyPath() ? '' : $v->getPropertyPath().': ').$v->getMessage();
            }
        }

        return $out;
    }

    /**
     * @return array{ok: bool, findings: list<array{level: string, source: string, code: string, message: string, subject: ?string}>,
     *     validate: array, lint?: array}
     */
    public function scene(string $session, ?string $lintFrames = null): array
    {
        $r = $this->baku->check($session, $lintFrames);
        $findings = [];
        foreach ($r['validate']['issues'] ?? [] as $i) {
            $findings[] = self::finding('validate', $i);
        }
        foreach ($r['lint']['findings'] ?? [] as $i) {
            $findings[] = self::finding('lint', $i);
        }

        return ['ok' => $r['ok'], 'findings' => $findings] + $r;
    }

    private static function finding(string $source, mixed $i): array
    {
        $i = \is_array($i) ? $i : ['message' => (string) $i];
        $subject = $i['object'] ?? $i['subject'] ?? (isset($i['a'], $i['b']) ? $i['a'].' × '.$i['b'] : null);

        return [
            'level' => strtolower((string) ($i['severity'] ?? $i['level'] ?? 'info')),
            'source' => $source,
            'code' => (string) ($i['code'] ?? $i['kind'] ?? $i['rule'] ?? ''),
            'message' => (string) ($i['message'] ?? $i['summary'] ?? json_encode($i)),
            'subject' => null === $subject ? null : (string) $subject,
        ];
    }
}

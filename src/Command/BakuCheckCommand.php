<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Command;

use Survos\BakuBundle\SceneCheck;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Exit 0 when the scene passes, 1 when a check found problems: usable as a gate in a pipeline or by an agent. */
#[AsCommand('baku:check', "Run a session's scene.validate, and scene.lint over frames, as one list of findings")]
final readonly class BakuCheckCommand
{
    public function __construct(private SceneCheck $check)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Session name')] string $session,
        #[Option('Also lint these frames, such as 1:48')] ?string $lint = null,
        #[Option('Print the whole report as JSON')] bool $json = false,
    ): int {
        if ([] !== $problems = $this->check->request($session)) {
            $io->error($problems);

            return 2;
        }
        $r = $this->check->scene($session, $lint);
        if ($json) {
            $io->writeln(json_encode($r, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));
        } elseif ([] === $r['findings']) {
            $io->success('The scene passes.');
        } else {
            $io->table(['level', 'from', 'code', 'subject', 'message'],
                array_map(static fn ($f) => [$f['level'], $f['source'], $f['code'], $f['subject'] ?? '', $f['message']], $r['findings']));
            $r['ok'] ? $io->note('Findings, but nothing that fails the check.') : $io->error('The scene fails its checks.');
        }

        return $r['ok'] ? 0 : 1;
    }
}

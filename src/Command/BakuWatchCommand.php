<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Command;

use Survos\Baku\BakuSocket;
use Survos\Baku\SceneState;
use Survos\BakuContracts\Request\WatchRequest;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * One line per change, short enough for an agent to read: frame, what was added, moved or removed, camera changes.
 *
 *   bin/console baku:watch s1                    # until Ctrl-C
 *   bin/console baku:watch s1 --once --json      # the snapshot as JSON (meshes left out)
 */
#[AsCommand('baku:watch', 'Follow a Baku session: what changes in the scene, frame by frame')]
final readonly class BakuWatchCommand
{
    public function __construct(private BakuSocket $socket, private ?ValidatorInterface $validator = null)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Session name')] string $session,
        #[Option('Sample at most every N ms (16-60000)')] int $interval = 100,
        #[Option('Stop after the snapshot')] bool $once = false,
        #[Option('Stop after N changes')] int $limit = 0,
        #[Option('Print the frames as JSON lines')] bool $json = false,
    ): int {
        $request = new WatchRequest($interval, $once);
        foreach ($this->validator?->validate($request) ?? [] as $v) {
            $io->error($v->getPropertyPath().': '.$v->getMessage());

            return 2;
        }
        $state = new SceneState();
        $n = 0;
        foreach ($this->socket->deltas($session, $request) as [$delta, $meshes]) {
            if ($json) {
                $io->writeln(json_encode(\Survos\BakuContracts\Hydrator::toWire($delta), \JSON_UNESCAPED_SLASHES));
            } else {
                $c = $state->apply(\Survos\BakuContracts\Hydrator::toWire($delta), $meshes);
                $io->writeln(sprintf('r%d f%s  +%d ~%d -%d%s%s', $delta->revision, $state->frame ?? '?', \count($c['added']), \count($c['changed']), \count($c['removed']),
                    $c['camera'] ? '  camera '.($state->camera['name'] ?? 'none') : '',
                    [] === $c['changed'] ? '' : '  '.implode(', ', \array_slice($c['changed'], 0, 6)).(\count($c['changed']) > 6 ? ' …' : '')));
            }
            if ($once || ($limit > 0 && ++$n >= $limit)) {
                break;
            }
        }

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Command;

use Survos\Baku\Baku;
use Survos\Baku\BakuError;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *   bin/console baku:call s1 session.info
 *   bin/console baku:call s1 scene.set_frame '{"frame":24}'.
 */
#[AsCommand('baku:call', 'Send one command to a Baku session and print its JSON result')]
final readonly class BakuCallCommand
{
    // The command argument is $call: Symfony Console reserves the name "command" for itself.
    public function __construct(private Baku $baku)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Session name')] string $session,
        #[Argument('Command, such as session.info or render.frame')] string $call,
        #[Argument('Parameters as a JSON object')] string $params = '{}',
        #[Option('Seconds to wait')] int $timeout = 600,
    ): int {
        $p = json_decode($params, true);
        if (!\is_array($p)) {
            $io->error('Parameters must be a JSON object.');

            return 2;
        }
        try {
            $io->writeln(json_encode($this->baku->call($session, $call, $p, $timeout), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));
        } catch (BakuError $e) {
            $io->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}

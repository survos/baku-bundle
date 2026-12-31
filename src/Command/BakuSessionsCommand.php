<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Command;

use Survos\Baku\Baku;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('baku:sessions', 'List Baku sessions and whether each answers on its own socket')]
final readonly class BakuSessionsCommand
{
    public function __construct(private Baku $baku)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = array_map(static fn ($s) => [$s->session, $s->state, $s->pid ?? '', $s->socket ? 'yes' : 'no'], $this->baku->sessions());
        [] === $rows ? $io->note('No Baku sessions.') : $io->table(['session', 'state', 'pid', 'socket'], $rows);

        return 0;
    }
}

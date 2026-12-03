<?php

namespace App\Command;

use App\Service\AccessRequestService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:requests:daily',
    description: 'Expires undecided requests past their end date and reminds responsible people about access they still have to close. Run once a day.',
)]
class DailyRequestsCommand extends Command
{
    public function __construct(private readonly AccessRequestService $service)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $expired = $this->service->expirePending();
        $io->writeln(sprintf('Expired %d pending request(s) past their end date.', $expired));

        $reminded = $this->service->remindOverdue();
        $io->writeln(sprintf('Sent %d reminder email(s) covering %d overdue access grant(s).', $reminded['approvers'], $reminded['requests']));

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Order;
use App\Entity\Shop;
use App\Repository\ShopRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Idempotent DB bootstrap for the MVP:
 *  - creates schema if missing,
 *  - seeds 1 shop + 8 orders if there are no shops yet,
 *  - `--reset` drops the schema first (destructive — dev only).
 */
#[AsCommand(name: 'app:db:init', description: 'Initialize MVP database schema and seed demo data.')]
final class InitDbCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ShopRepository $shopRepo,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('reset', null, InputOption::VALUE_NONE, 'Drop schema before creating (destructive).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();

        if ($input->getOption('reset')) {
            $io->warning('Dropping existing schema...');
            $tool->dropSchema($metadata);
        }

        $io->section('Creating schema (idempotent)');
        $sqls = $tool->getUpdateSchemaSql($metadata);
        if ($sqls === []) {
            $io->writeln('  schema is already up to date');
        } else {
            $tool->updateSchema($metadata);
            $io->writeln(sprintf('  applied %d statements', count($sqls)));
        }

        $existingShops = $this->shopRepo->count([]);
        if ($existingShops > 0) {
            $io->success(sprintf('Schema ready. %d shop(s) already present — skipping seed.', $existingShops));
            return Command::SUCCESS;
        }

        $io->section('Seeding demo data');
        $shop = new Shop('Главный салон цветов');
        $this->em->persist($shop);
        $this->em->flush();

        $samples = [
            ['A-1001', '1990', 'Иван'],
            ['A-1002', '2490', 'Анна'],
            ['A-1003', '4500', 'Мария'],
            ['A-1004', '850',  'Олег'],
            ['A-1005', '3200', 'Светлана'],
            ['A-1006', '15990', 'Дмитрий'],
            ['A-1007', '750',  'Екатерина'],
            ['A-1008', '6300', 'Артём'],
        ];

        foreach ($samples as [$number, $total, $name]) {
            $order = new Order($shop->getId(), $number, $total, $name);
            $this->em->persist($order);
        }
        $this->em->flush();

        $io->success(sprintf(
            'Seeded shop #%d "%s" with %d orders.',
            $shop->getId(),
            $shop->getName(),
            count($samples),
        ));

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'app:seed-data',
    description: 'Seed development data'
)]
final class SeedDataCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $physician = new DoctrinePhysician(
            '550e8400-e29b-41d4-a716-446655440001',
            'Dr. Smith',
            'Europe/Warsaw'
        );

        $this->entityManager->persist($physician);

        $baseDate = new \DateTimeImmutable('tomorrow 08:00:00');
        for ($i = 0; $i < 10; ++$i) {
            $start = $baseDate->modify('+'.($i * 30).' minutes');
            $end = $start->modify('+30 minutes');

            $slot = new DoctrineAppointmentSlot(
                Uuid::v4()->toRfc4122(),
                $physician->getId(),
                $start,
                $end,
                1,
                'free'
            );

            $this->entityManager->persist($slot);
        }

        $this->entityManager->flush();

        $output->writeln('Seeded 1 physician and 10 appointment slots.');

        return Command::SUCCESS;
    }
}

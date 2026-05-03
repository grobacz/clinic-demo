<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Model\PhysicianId;
use App\Domain\Model\TimeRange;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Service\AvailabilityEngine;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAvailabilityException;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAvailabilityRule;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;

final class DefaultAvailabilityEngine implements AvailabilityEngine
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AppointmentRepository $appointmentRepository,
        private AppointmentSlotRepository $slotRepository
    ) {
    }

    /**
     * @return TimeRange[]
     */
    public function generateSlots(
        PhysicianId $physicianId,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to
    ): array {
        $physician = $this->fetchPhysician($physicianId);
        $timezone = new \DateTimeZone($physician->getTimezone());

        $rules = $this->fetchActiveRules($physicianId, $from, $to);
        $exceptions = $this->fetchExceptions($physicianId, $from, $to);

        $potentialSlots = $this->expandRulesToSlots($rules, $from, $to, $timezone);
        $filteredSlots = $this->applyExceptions($potentialSlots, $exceptions);

        return $this->filterOccupiedSlots($physicianId, $filteredSlots, $from, $to);
    }

    private function fetchPhysician(PhysicianId $physicianId): DoctrinePhysician
    {
        $physician = $this->entityManager->find(DoctrinePhysician::class, $physicianId->toString());
        if ($physician === null) {
            throw new \InvalidArgumentException(sprintf('Physician %s not found', $physicianId->toString()));
        }

        return $physician;
    }

    /**
     * @return DoctrineAvailabilityRule[]
     */
    private function fetchActiveRules(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('r')
            ->from(DoctrineAvailabilityRule::class, 'r')
            ->where('r.physicianId = :physicianId')
            ->andWhere('r.validFrom <= :to')
            ->andWhere('r.validTo IS NULL OR r.validTo >= :from')
            ->setParameter('physicianId', $physicianId->toString())
            ->setParameter('from', $from)
            ->setParameter('to', $to);

        $results = $qb->getQuery()->getResult();
        if (!is_array($results)) {
            return [];
        }

        $rules = [];
        foreach ($results as $rule) {
            if ($rule instanceof DoctrineAvailabilityRule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /**
     * @return DoctrineAvailabilityException[]
     */
    private function fetchExceptions(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('e')
            ->from(DoctrineAvailabilityException::class, 'e')
            ->where('e.physicianId = :physicianId')
            ->andWhere('e.date >= :fromDate')
            ->andWhere('e.date <= :toDate')
            ->setParameter('physicianId', $physicianId->toString())
            ->setParameter('fromDate', $from->format('Y-m-d'))
            ->setParameter('toDate', $to->format('Y-m-d'));

        $results = $qb->getQuery()->getResult();
        if (!is_array($results)) {
            return [];
        }

        $exceptions = [];
        foreach ($results as $exception) {
            if ($exception instanceof DoctrineAvailabilityException) {
                $exceptions[] = $exception;
            }
        }

        return $exceptions;
    }

    /**
     * @param DoctrineAvailabilityRule[] $rules
     * @return TimeRange[]
     */
    private function expandRulesToSlots(array $rules, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeZone $timezone): array
    {
        $slots = [];
        $current = $from;

        while ($current <= $to) {
            $dayOfWeek = (int) $current->format('N');
            foreach ($rules as $rule) {
                if ($rule->getDayOfWeek() === $dayOfWeek) {
                    $timeRange = $this->createTimeRangeForDate($current, $rule->getStartTime(), $rule->getEndTime(), $timezone);
                    if ($timeRange !== null) {
                        $slots[] = $timeRange;
                    }
                }
            }
            $current = $current->modify('+1 day');
        }

        return $slots;
    }

    private function createTimeRangeForDate(\DateTimeImmutable $date, string $start, string $end, \DateTimeZone $timezone): ?TimeRange
    {
        $startHour = (int) substr($start, 0, 2);
        $startMinute = (int) substr($start, 3, 2);
        $endHour = (int) substr($end, 0, 2);
        $endMinute = (int) substr($end, 3, 2);

        $dateStr = $date->format('Y-m-d');
        $startLocal = \DateTimeImmutable::createFromFormat('Y-m-d H:i', sprintf('%s %02d:%02d', $dateStr, $startHour, $startMinute), $timezone);
        $endLocal = \DateTimeImmutable::createFromFormat('Y-m-d H:i', sprintf('%s %02d:%02d', $dateStr, $endHour, $endMinute), $timezone);

        if ($startLocal === false || $endLocal === false) {
            return null;
        }

        $startUtc = $startLocal->setTimezone(new \DateTimeZone('UTC'));
        $endUtc = $endLocal->setTimezone(new \DateTimeZone('UTC'));

        if ($this->isInDstGap($startLocal, $timezone)) {
            return null;
        }

        return new TimeRange($startUtc, $endUtc);
    }

    private function isInDstGap(\DateTimeImmutable $localTime, \DateTimeZone $timezone): bool
    {
        $originalOffset = $timezone->getOffset($localTime);
        $utcTime = $localTime->setTimezone(new \DateTimeZone('UTC'));
        $roundTripped = $utcTime->setTimezone($timezone);

        $roundTrippedOffset = $timezone->getOffset($roundTripped);

        return $originalOffset !== $roundTrippedOffset
            || $localTime->format('H:i') !== $roundTripped->format('H:i');
    }

    /**
     * @param TimeRange[] $slots
     * @param DoctrineAvailabilityException[] $exceptions
     * @return TimeRange[]
     */
    private function applyExceptions(array $slots, array $exceptions): array
    {
        $exceptionMap = [];
        foreach ($exceptions as $e) {
            $exceptionMap[$e->getDate()->format('Y-m-d')] = $e->isAvailable();
        }

        return array_filter($slots, function (TimeRange $slot) use ($exceptionMap) {
            $dateKey = $slot->start()->format('Y-m-d');
            if (isset($exceptionMap[$dateKey])) {
                return $exceptionMap[$dateKey];
            }

            return true;
        });
    }

    /**
     * @param TimeRange[] $slots
     * @return TimeRange[]
     */
    private function filterOccupiedSlots(PhysicianId $physicianId, array $slots, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $appointments = $this->appointmentRepository->findByPhysicianAndRange($physicianId, $from, $to);

        return array_filter($slots, function (TimeRange $slot) use ($appointments) {
            foreach ($appointments as $app) {
                $appointmentSlot = $this->slotRepository->find($app->slotId());
                if ($appointmentSlot !== null && $slot->overlaps($appointmentSlot->timeRange())) {
                    return false;
                }
            }

            return true;
        });
    }
}

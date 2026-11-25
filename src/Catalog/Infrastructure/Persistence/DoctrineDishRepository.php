<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence;

use App\Catalog\Domain\Model\Dish;
use App\Catalog\Domain\Repository\DishRepository;
use App\Shared\Domain\Exception\NotFoundException;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Infrastructure\Persistence\QueryResult;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * DishRepository over Doctrine; see DoctrineProductRepository for why it
 * wraps the EntityManager, and DoctrineComponentRepository for why lists
 * fetch-join their lines. findByIds() and all() promise no order.
 */
final readonly class DoctrineDishRepository implements DishRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function get(DishId $id): Dish
    {
        return $this->entityManager->find(Dish::class, $id) ?? throw new NotFoundException('Dish', $id->value);
    }

    public function findByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $query = $this->withLines()
            ->where('d.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (DishId $id): string => $id->value, $ids), ArrayParameterType::STRING)
            ->getQuery();

        return QueryResult::listOf(Dish::class, $query->getResult());
    }

    public function all(): array
    {
        return QueryResult::listOf(Dish::class, $this->withLines()->getQuery()->getResult());
    }

    public function add(Dish $dish): void
    {
        $this->entityManager->persist($dish);
    }

    private function withLines(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('d', 'l')
            ->from(Dish::class, 'd')
            ->leftJoin('d.ingredients', 'l');
    }
}

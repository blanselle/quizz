<?php

namespace App\Repository;

use App\Entity\ProviderFile;
use App\Enum\ProviderFileStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProviderFile>
 */
class ProviderFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProviderFile::class);
    }

    /**
     * Files that were uploaded and never confirmed deleted.
     *
     * @return list<ProviderFile>
     */
    public function findNotDeleted(\DateTimeImmutable $olderThan): array
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.status != :deleted')
            ->andWhere('f.createdAt < :olderThan')
            ->setParameter('deleted', ProviderFileStatus::Deleted)
            ->setParameter('olderThan', $olderThan)
            ->orderBy('f.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}

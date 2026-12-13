<?php

namespace Wexample\SymfonySearch\Service;

use Closure;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonySearch\Class\SearchableEntity;
use Wexample\SymfonySearch\Class\SearchQuery;
use Wexample\SymfonySearch\Class\SearchScore;
use Wexample\SymfonySearch\Entity\SearchResult;
use Wexample\SymfonySearch\Interface\SearchScoringInterface;

/**
 * Searching one entity from what its attribute declared.
 *
 * Held apart from the providers because two of them need it and neither owns
 * it: the generic provider runs it over every entity that declared no provider
 * of its own, and a hand-written provider runs it over its single entity after
 * having narrowed the query.
 *
 * Filtering is SQL and ranking is PHP, as decided: each field adds the clause
 * its kind allows for the query's shape, the rows come back, and each is scored
 * through the same builder — by the declared fields, or by the scoring class
 * the attribute names.
 */
class EntitySearchRunner
{
    /**
     * How many rows are read for each row shown.
     *
     * The score is computed after the query, so the query cannot order by it:
     * asking the database for exactly what is shown would mean showing the
     * first rows it happened to return rather than the best ones. Two is the
     * legacy's figure — a widening of the window, not a fix for it.
     */
    public const int FETCH_FACTOR = 2;

    public const string ALIAS = 'e';

    private const string PARAMETER_PREFIX = 'search_';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[AutowireLocator(SearchScoringInterface::TAG)]
        private readonly ContainerInterface $scorings,
        private readonly Security $security,
    ) {
    }

    /**
     * Whether the reader may find this entity at all: the role its attribute
     * names, if it names one. Asked here, where every entity search passes —
     * the generic provider, a provider of its own, a field checking a posted
     * id — so that no road around it exists.
     */
    public function isGranted(SearchableEntity $searchableEntity): bool
    {
        $role = $searchableEntity->getRole();

        return null === $role || $this->security->isGranted($role);
    }

    /**
     * @param Closure(QueryBuilder, SearchQuery): void|null $configureQuery
     *
     * @return iterable<SearchResult>
     */
    public function run(
        SearchableEntity $searchableEntity,
        SearchQuery $query,
        ?Closure $configureQuery = null,
    ): iterable {
        if (! $this->isGranted($searchableEntity)) {
            return;
        }

        $builder = $this->createQueryBuilder($searchableEntity, $query);

        // No field could be asked this shape of query: nothing to fetch, and
        // an unconstrained query would have returned the table.
        if (null === $builder) {
            return;
        }

        if ($configureQuery instanceof Closure) {
            $configureQuery($builder, $query);
        }

        foreach ($builder->getQuery()->getResult() as $entity) {
            yield $this->createResult($searchableEntity, $entity, $query);
        }
    }

    /**
     * The query over the declared fields, or null when none of them can be
     * looked for what was typed.
     */
    public function createQueryBuilder(
        SearchableEntity $searchableEntity,
        SearchQuery $query
    ): ?QueryBuilder {
        $builder = $this
            ->entityManager
            ->createQueryBuilder()
            ->select(self::ALIAS)
            ->from($searchableEntity->className, self::ALIAS);

        // Nothing typed: every record, as many as asked — what a provider
        // listing when empty narrows and orders itself (configureQuery()).
        if ($query->isEmpty()) {
            return $builder->setMaxResults($query->maxResults);
        }

        $orX = $builder->expr()->orX();

        foreach ($searchableEntity->fields as $index => $field) {
            $clause = $field->constrain($builder, self::ALIAS, $query, self::PARAMETER_PREFIX.$index);

            if (null !== $clause) {
                $orX->add($clause);
            }
        }

        if (0 === $orX->count()) {
            return null;
        }

        return $builder
            ->where($orX)
            ->setMaxResults($query->maxResults * self::FETCH_FACTOR);
    }

    /**
     * The record of this id, if the search could have answered it here — the
     * same context, the same narrowing a provider adds — or null.
     *
     * What a form field checks a posted id against: an id is only a picked
     * record if it is one the person could have been offered, and an entity
     * existing is not reason enough.
     *
     * @param Closure(QueryBuilder, SearchQuery): void|null $configureQuery
     */
    public function find(
        SearchableEntity $searchableEntity,
        string $id,
        SearchQuery $query,
        ?Closure $configureQuery = null,
    ): ?AbstractEntity {
        if (! $searchableEntity->isInContext($query->context) || ! $this->isGranted($searchableEntity)) {
            return null;
        }

        $metadata = $this->entityManager->getClassMetadata($searchableEntity->className);
        $idField = $metadata->getSingleIdentifierFieldName();

        $builder = $this
            ->entityManager
            ->createQueryBuilder()
            ->select(self::ALIAS)
            ->from($searchableEntity->className, self::ALIAS)
            ->where(self::ALIAS.'.'.$idField.' = :'.self::PARAMETER_PREFIX.'id');

        $idType = $metadata->getTypeOfField($idField);

        try {
            // Read as the column holds it: a uuid is compared as a uuid and
            // not as the text it was posted as.
            $value = Type::getType($idType)->convertToPHPValue(
                $id,
                $this->entityManager->getConnection()->getDatabasePlatform()
            );
        } catch (ConversionException) {
            // Not even the shape of an id: nothing to look for.
            return null;
        }

        $builder->setParameter(self::PARAMETER_PREFIX.'id', $value, $idType);

        if ($configureQuery instanceof Closure) {
            $configureQuery($builder, $query);
        }

        return $builder->getQuery()->getOneOrNullResult();
    }

    /**
     * What a record is shown as — its title, subtitle, icon and link — with no
     * score, there being no query: a value a field opens with, a record named
     * elsewhere than in a list of results.
     */
    public function describe(
        SearchableEntity $searchableEntity,
        AbstractEntity $entity,
    ): SearchResult {
        $searchable = $searchableEntity->searchable;

        $titleField = $searchableEntity->getTitleField();

        $result = new SearchResult(
            // The type of an entity result is the entity, not whichever
            // provider found it: a client asking for `invoice` gets invoices
            // and never learns who answered.
            $searchableEntity->getType(),
            (string) $entity->getId(),
            null === $titleField
                ? ''
                : (string) ClassHelper::getFieldGetterValueOrDefault($entity, $titleField, '')
        );

        $result->setIcon($searchable->icon);

        if ($searchable->subtitleField) {
            $result->setSubtitle(
                ClassHelper::getFieldGetterValueOrDefault(
                    $entity,
                    $searchable->subtitleField
                )
            );
        }

        if ($searchableEntity->getRoute()) {
            $result->setUrl(
                $this->urlGenerator->generate(
                    $searchableEntity->getRoute(),
                    ['id' => (string) $entity->getId()]
                )
            );
        }

        return $result;
    }

    private function createResult(
        SearchableEntity $searchableEntity,
        AbstractEntity $entity,
        SearchQuery $query
    ): SearchResult {
        return $this
            ->describe($searchableEntity, $entity)
            ->setScore($this->score($searchableEntity, $entity, $query));
    }

    /**
     * The declared fields, said to the builder one by one — unless the
     * attribute names a class, which then says it all.
     */
    private function score(
        SearchableEntity $searchableEntity,
        AbstractEntity $entity,
        SearchQuery $query
    ): float {
        $score = new SearchScore($query);
        $scoringClass = $searchableEntity->getScoringClass();

        if (null !== $scoringClass) {
            /** @var SearchScoringInterface $scoring */
            $scoring = $this->scorings->get($scoringClass);
            $scoring->score($query, $entity, $score);

            return $score->getPoints();
        }

        foreach ($searchableEntity->fields as $field) {
            $field->score(
                $score,
                ClassHelper::getFieldGetterValueOrDefault($entity, $field->name)
            );
        }

        return $score->getPoints();
    }
}

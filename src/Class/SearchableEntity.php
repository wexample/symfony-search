<?php

namespace Wexample\SymfonySearch\Class;

use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonySearch\Attribute\AbstractSearchField;
use Wexample\SymfonySearch\Attribute\Searchable;
use Wexample\SymfonySearch\Enum\SearchContext;

/**
 * One entity class, what its attribute said about it, and the fields its
 * properties declared — resolved once by the registry.
 *
 * The three travel together because none is usable alone: the attribute says
 * nothing about which columns to look in, the properties say nothing about
 * where the entity may be found, and the class says nothing at all.
 */
final readonly class SearchableEntity
{
    /** The searches across everything, where an entity naming no context is found. */
    private const array SHARED_CONTEXTS = [
        SearchContext::DEFAULT->value,
        SearchContext::HEADER->value,
    ];

    public function __construct(
        /** @var class-string */
        public string $className,
        public Searchable $searchable,
        /** @var array<AbstractSearchField> in the order the properties declare them */
        public array $fields,
        /** The page a result leads to, given by the application (`routes`) over the attribute's. */
        private ?string $route = null,
    ) {
    }

    /**
     * The route a result links to, receiving the entity id as `id`: the one
     * the application gives, else the attribute's; none, and a result carries
     * no url.
     */
    public function getRoute(): ?string
    {
        return $this->route ?? $this->searchable->route;
    }

    /**
     * The name this kind of result answers to, on the wire and in a query's
     * `type` — `invoice` for `App\Entity\Invoice`.
     */
    public function getType(): string
    {
        return ClassHelper::getTableizedName($this->className);
    }

    /**
     * Which property is shown as the title. The attribute may name one; failing
     * that it is the first field declared, and failing that the entity is
     * findable on nothing and has no title to show.
     */
    public function getTitleField(): ?string
    {
        return $this->searchable->titleField ?? ($this->fields[0]->name ?? null);
    }

    /**
     * The class saying what a record of this entity is worth, or null when the
     * declared fields say it all.
     *
     * @return class-string|null
     */
    public function getScoringClass(): ?string
    {
        return $this->searchable->scoring;
    }

    /** Whether a provider written by hand answers for this entity. */
    public function hasOwnProvider(): bool
    {
        return $this->searchable->provider;
    }

    /** The role a reader must hold for this entity to answer, or null for none of its own. */
    public function getRole(): ?string
    {
        return $this->searchable->role;
    }

    /**
     * An entity naming no context is found by the searches across everything —
     * `default`, `header` — and by them only: a context of its own, a form
     * field's or a picker's, is answered by the kinds that declare it, else
     * every entity declaring nothing would answer it too and no field could
     * ever have a context to itself.
     */
    public function isInContext(string $context): bool
    {
        if ([] === $this->searchable->contexts) {
            return in_array($context, self::SHARED_CONTEXTS, true);
        }

        return in_array($context, $this->searchable->contexts, true);
    }
}

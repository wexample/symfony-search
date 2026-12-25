<?php

declare(strict_types=1);

namespace Wexample\SymfonySearch\Tests\Unit\Class\Provider;

use PHPUnit\Framework\TestCase;
use Wexample\SymfonySearch\Attribute\Searchable;
use Wexample\SymfonySearch\Class\Provider\EntitySearchProvider;
use Wexample\SymfonySearch\Class\SearchableEntity;
use Wexample\SymfonySearch\Class\SearchQuery;
use Wexample\SymfonySearch\Service\EntitySearchRunner;
use Wexample\SymfonySearch\Service\SearchableRegistry;

class EntitySearchProviderTest extends TestCase
{
    /**
     * @var list<string> the types of the entities queried, in order
     */
    private array $queried = [];

    private EntitySearchProvider $provider;

    protected function setUp(): void
    {
        $registry = $this->createStub(SearchableRegistry::class);
        $registry->method('all')->willReturn([
            'invoice' => new SearchableEntity('App\Entity\Invoice', new Searchable(), []),
            'project' => new SearchableEntity('App\Entity\Project', new Searchable(), []),
        ]);

        $runner = $this->createStub(EntitySearchRunner::class);
        $runner->method('run')->willReturnCallback(function (SearchableEntity $entity): iterable {
            $this->queried[] = $entity->getType();

            return [];
        });

        $this->provider = new EntitySearchProvider($registry, $runner);
    }

    public function testEveryEntityIsQueriedWhenNoTypeIsAsked(): void
    {
        [...$this->provider->provide(new SearchQuery('dup'))];

        $this->assertSame(['invoice', 'project'], $this->queried);
    }

    public function testOnlyTheEntitiesOfAnAskedTypeAreQueried(): void
    {
        $query = new SearchQuery('dup', types: ['project']);

        $this->assertTrue($this->provider->supports($query));
        [...$this->provider->provide($query)];

        $this->assertSame(['project'], $this->queried);
        // A type no entity has: nothing for this provider to answer.
        $this->assertFalse($this->provider->supports(new SearchQuery('dup', types: ['route'])));
    }
}

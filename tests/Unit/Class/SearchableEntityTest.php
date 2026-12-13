<?php

namespace Wexample\SymfonySearch\Tests\Unit\Class;

use PHPUnit\Framework\TestCase;
use Wexample\SymfonySearch\Attribute\Searchable;
use Wexample\SymfonySearch\Class\SearchableEntity;

class SearchableEntityTest extends TestCase
{
    public function testTheApplicationsRouteOutweighsTheAttributes(): void
    {
        $entity = new SearchableEntity('App\Entity\Thing', new Searchable(route: 'thing_package'), [], 'thing_show');

        $this->assertSame('thing_show', $entity->getRoute());
    }

    public function testTheAttributesRouteWhenTheApplicationGivesNone(): void
    {
        $this->assertSame('thing_package', (new SearchableEntity('App\Entity\Thing', new Searchable(route: 'thing_package'), []))->getRoute());
        $this->assertNull((new SearchableEntity('App\Entity\Thing', new Searchable(), []))->getRoute());
    }
}

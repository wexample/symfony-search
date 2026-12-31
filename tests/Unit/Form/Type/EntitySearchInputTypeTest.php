<?php

declare(strict_types=1);

namespace Wexample\SymfonySearch\Tests\Unit\Form\Type;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;
use Wexample\SymfonySearch\Attribute\Searchable;
use Wexample\SymfonySearch\Class\SearchableEntity;
use Wexample\SymfonySearch\Form\Type\EntitySearchInputType;
use Wexample\SymfonySearch\Service\EntityPicker;
use Wexample\SymfonySearch\Service\SearchableRegistry;

class EntitySearchInputTypeTest extends TestCase
{
    private const string CONTEXT = 'form_invoice';

    /**
     * @return iterable<string, array{array<string, mixed>, bool|string|null}>
     */
    public static function placeholders(): iterable
    {
        yield 'none said' => [[], null];
        yield 'its own translation' => [['placeholder' => true], true];
        yield 'a key' => [['placeholder' => 'field.other.placeholder'], 'field.other.placeholder'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('placeholders')]
    public function testThePlaceholderReachesTheTheme(array $options, bool|string|null $expected): void
    {
        $invoice = new SearchableEntity('App\Entity\Invoice', new Searchable(contexts: [self::CONTEXT]), []);

        $registry = $this->createStub(SearchableRegistry::class);
        $registry->method('get')->willReturn($invoice);
        $registry->method('all')->willReturn(['invoice' => $invoice]);

        $type = new EntitySearchInputType(
            $registry,
            $this->createStub(EntityPicker::class),
            $this->createStub(EntityManagerInterface::class),
        );

        $view = Forms::createFormFactoryBuilder()
            ->addType($type)
            ->getFormFactory()
            ->create(EntitySearchInputType::class, null, [
                EntitySearchInputType::OPTION_ENTITY_TYPE => 'invoice',
                EntitySearchInputType::OPTION_SEARCH_CONTEXT => self::CONTEXT,
                ...$options,
            ])
            ->createView();

        $this->assertSame($expected, $view->vars['placeholder']);
    }
}

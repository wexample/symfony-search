<?php

namespace Wexample\SymfonySearch\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyHelpers\DependencyInjection\AbstractWexampleSymfonyExtension;
use Wexample\SymfonySearch\Interface\SearchProviderInterface;
use Wexample\SymfonySearch\Interface\SearchScoringInterface;

class WexampleSymfonySearchExtension extends AbstractWexampleSymfonyExtension
{
    /** The one form block this package adds, holding the field it offers. */
    public const string FORM_THEME = '@WexampleSymfonySearchBundle/form/form_theme.html.twig';

    public function prepend(ContainerBuilder $container): void
    {
        parent::prepend($container);

        if (! $container->hasExtension('twig')) {
            return;
        }

        // Themes are merged, so this adds a block rather than replacing what
        // `wexample/symfony-forms` declared.
        $container->prependExtensionConfig('twig', [
            'form_themes' => [self::FORM_THEME],
        ]);
    }

    public const PARAMETER_MINIMUM_ROLE = 'wexample_symfony_search.minimum_role';

    public const PARAMETER_MAX_RESULTS = 'wexample_symfony_search.max_results';

    public const PARAMETER_MAX_RESULTS_LIMIT = 'wexample_symfony_search.max_results_limit';

    public const PARAMETER_MAX_TERMS_LENGTH = 'wexample_symfony_search.max_terms_length';

    public const PARAMETER_EXCLUDED = 'wexample_symfony_search.excluded';

    public const PARAMETER_ROUTES = 'wexample_symfony_search.routes';

    public function load(
        array $configs,
        ContainerBuilder $container
    ): void {
        $this->loadConfig(
            __DIR__,
            $container
        );

        // Tagging on the interface rather than through a compiler pass: a
        // provider written in the host application is autoconfigured like any
        // other service, so it joins the iterator without the application
        // knowing the tag name.
        $container
            ->registerForAutoconfiguration(SearchProviderInterface::class)
            ->addTag(SearchProviderInterface::TAG);

        // A scoring class is named on the attribute and fetched by that name:
        // the tag is what lets a locator hand it back, wired like any service.
        $container
            ->registerForAutoconfiguration(SearchScoringInterface::class)
            ->addTag(SearchScoringInterface::TAG);

        $config = $this->processConfiguration(
            new Configuration(),
            $configs
        );

        $container->setParameter(
            self::PARAMETER_MINIMUM_ROLE,
            $config['minimum_role']
        );

        $container->setParameter(
            self::PARAMETER_MAX_RESULTS,
            $config['max_results']
        );

        $container->setParameter(
            self::PARAMETER_MAX_RESULTS_LIMIT,
            $config['max_results_limit']
        );

        $container->setParameter(
            self::PARAMETER_MAX_TERMS_LENGTH,
            $config['max_terms_length']
        );

        $container->setParameter(
            self::PARAMETER_EXCLUDED,
            $config['excluded']
        );

        $container->setParameter(
            self::PARAMETER_ROUTES,
            $config['routes']
        );
    }
}

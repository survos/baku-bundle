<?php

declare(strict_types=1);

namespace Survos\BakuBundle;

use Survos\Baku\Baku;
use Survos\Baku\BakuSocket;
use Survos\Kit\AbstractSurvosBundle;
use Survos\Kit\Routing\ConfigurableRoutesInterface;
use Survos\Kit\SurvosKitBundle;
use Survos\Kit\Traits\HasConfigurableRoutes;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\RequiredBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Baku in a Symfony app:
 *
 *     survos_baku:
 *         home: '%env(default::BAKU_HOME)%'      # a self-contained install; empty uses `ba` from PATH
 *         output_dir: '%kernel.project_dir%/var/baku'
 *
 * Autowire Survos\Baku\Baku for commands, BakuSocket for watch, seek and playback packs, and BakuPaths for output
 * locations. Sessions are found by name at call time: each running session has its own socket and token in
 * <runtime>/sessions/<name>.json, so nothing here holds a port or a token.
 */
#[RequiredBundle(SurvosKitBundle::class)]
// Symfony\Component\HttpKernel\Bundle\Bundle <-- Flex auto-registration marker (see Survos\Kit\AbstractSurvosBundle)
final class SurvosBakuBundle extends AbstractSurvosBundle implements ConfigurableRoutesInterface
{
    use HasConfigurableRoutes;

    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $this->addRouteOptions($children, '/baku');
        $children
            ->scalarNode('home')->defaultNull()->info('A self-contained Baku install (bin/ba, runtime/, cache/shaders, xdg/), such as %env(default::BAKU_HOME)%. Empty uses `ba` from PATH with Baku\'s defaults.')->end()
            ->scalarNode('runtime_dir')->defaultNull()->info('Where sessions keep their sockets and tokens. Defaults to <home>/runtime, else BAKU_RUNTIME_DIR, else ~/.baku.')->end()
            ->booleanNode('socket')->defaultTrue()->info('Talk to running sessions over their own socket (about 0.03 ms a call). Off sends every call through `ba`. An env placeholder such as %env(bool:BAKU_SOCKET)% works.')->end()
            ->scalarNode('working_dir')->defaultValue('%kernel.project_dir%')->info('Working directory for `ba`.')->end()
            ->scalarNode('output_dir')->defaultValue('%kernel.project_dir%/var/baku')->info('Absolute directory for renders this app asks for (camera stills and the like). Baku resolves relative paths against its own directory, so the bundle always passes absolute ones under this.')->end()
            ->arrayNode('camera')->addDefaultsIfNotSet()->info('The baku_camera Twig component and its image route.')->children()
                ->scalarNode('role')->defaultValue('ROLE_ADMIN')->info('Who may render a session camera outside debug mode. The route can render any running session\'s scene.')->end()
                ->enumNode('preset')->values(['workbench', 'eevee_fast', 'scene', 'wireframe', 'eevee_full'])->defaultValue('workbench')->end()
                ->integerNode('width')->min(4)->max(4096)->defaultValue(640)->end()
                ->integerNode('height')->min(4)->max(4096)->defaultValue(360)->end()
                ->integerNode('max_age')->min(0)->defaultValue(2)->info('Seconds a rendered still is reused for the same session, camera, frame and size.')->end()
            ->end()->end()
        ->end();
    }

    /**
     * @param array{home: ?string, runtime_dir: ?string, socket: bool, working_dir: string, output_dir: string,
     *     camera: array{role: string, preset: string, width: int, height: int, max_age: int}} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        parent::loadExtension($config, $container, $builder);
        $home = '' === ($config['home'] ?? '') ? null : $config['home'];
        $runtime = '' === ($config['runtime_dir'] ?? '') ? null : $config['runtime_dir'];

        $services = $container->services();
        $services->set(BakuPaths::class)->args([$home, $runtime, $config['output_dir']]);
        $services->set(BakuSocket::class)->factory([service(BakuPaths::class), 'socket']);
        // socket may be an env placeholder (%env(bool:BAKU_SOCKET)%), so Baku decides at runtime, not the container.
        $services->set(Baku::class)->args([$home, $config['working_dir'], null, $config['socket'], service(BakuSocket::class), $runtime]);
        $services->set(SceneCheck::class)->args([service(Baku::class), service('validator')->nullOnInvalid()]);
        $container->parameters()->set('survos_baku.camera', $config['camera']);
    }
}

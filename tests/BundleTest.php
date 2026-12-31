<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Baku\Baku;
use Survos\Baku\BakuSocket;
use Survos\BakuBundle\BakuPaths;
use Survos\BakuBundle\SceneCheck;
use Survos\BakuBundle\SurvosBakuBundle;
use Survos\BakuBundle\Twig\Components\Camera;
use Survos\BakuContracts\Request\RenderFrameRequest;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class BundleTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/baku-bundle-'.bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
    }

    public static function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function container(array $config = []): ContainerBuilder
    {
        $b = new ContainerBuilder();
        $b->setParameter('kernel.debug', false);
        $b->setParameter('kernel.project_dir', $this->root);
        $b->register('validator', ValidatorInterface::class)->setFactory([self::class, 'validator']);
        $b->setAlias(ValidatorInterface::class, 'validator');
        $ext = (new SurvosBakuBundle())->getContainerExtension();
        self::assertSame('survos_baku', $ext->getAlias());
        $ext->load([$config], $b);
        foreach ([Baku::class, BakuSocket::class, BakuPaths::class, SceneCheck::class] as $id) {
            $b->getDefinition($id)->setPublic(true);
        }
        $b->compile();

        return $b;
    }

    public function testDefaultsPointAtTheProjectAndTheHome(): void
    {
        $c = $this->container(['home' => $this->root.'/baku']);
        self::assertSame($this->root.'/baku/runtime', $c->get(BakuPaths::class)->runtimeDir());
        self::assertSame($this->root.'/baku/runtime', $c->get(Baku::class)->runtimeDir());
        self::assertSame($c->get(BakuSocket::class), $c->get(Baku::class)->socket());
        self::assertSame(['role' => 'ROLE_ADMIN', 'preset' => 'workbench', 'width' => 640, 'height' => 360, 'max_age' => 2], $c->getParameter('survos_baku.camera'));
    }

    public function testSocketOffSendsEverythingThroughBa(): void
    {
        $c = $this->container(['socket' => false, 'runtime_dir' => $this->root.'/rt']);
        self::assertNull($c->get(Baku::class)->socket());
        self::assertSame($this->root.'/rt', $c->get(BakuPaths::class)->runtimeDir());
    }

    public function testOutputPathsStayUnderTheOutputDirectory(): void
    {
        $paths = $this->container()->get(BakuPaths::class);
        $p = $paths->output('camera/s1/purse-24.png');
        self::assertSame($this->root.'/var/baku/camera/s1/purse-24.png', $p);
        self::assertDirectoryExists(\dirname($p));
        foreach (['../x.png', 'camera/../../x.png', ''] as $bad) {
            try {
                $paths->output($bad);
                self::fail("$bad was accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRequestCheckUsesTheContractAttributes(): void
    {
        $check = $this->container()->get(SceneCheck::class);
        self::assertSame([], $check->request('stills-s01', new RenderFrameRequest(frame: 1, path: '/abs/a.png', preset: 'workbench')));
        $problems = $check->request('../etc', new RenderFrameRequest(path: 'rel.png', samples: 0));
        self::assertCount(3, $problems);
        self::assertStringContainsString('session name', $problems[0]);
    }

    public function testEveryCommandHasAUsableDefinition(): void
    {
        $c = $this->container();
        $app = new \Symfony\Component\Console\Application();
        $app->addCommand(new \Survos\BakuBundle\Command\BakuSessionsCommand($c->get(Baku::class)));
        $app->addCommand(new \Survos\BakuBundle\Command\BakuCallCommand($c->get(Baku::class)));
        $app->addCommand(new \Survos\BakuBundle\Command\BakuWatchCommand($c->get(BakuSocket::class)));
        $app->addCommand(new \Survos\BakuBundle\Command\BakuCheckCommand($c->get(SceneCheck::class)));
        foreach (['baku:sessions', 'baku:call', 'baku:watch', 'baku:check'] as $name) {
            // merging with the application's definition is where a reserved name such as "command" fails
            $app->find($name)->mergeApplicationDefinition();
            self::assertStringContainsString($name, $app->find($name)->getSynopsis());
        }
        self::assertSame(['command', 'session', 'call', 'params'], array_keys($app->find('baku:call')->getDefinition()->getArguments()));
    }

    public function testCameraComponentQuery(): void
    {
        $cam = new Camera();
        $cam->session = 's1';
        $cam->camera = 'purse';
        $cam->frame = 24;
        self::assertSame(['session' => 's1', '_format' => 'png', 'camera' => 'purse', 'frame' => 24], $cam->query());
    }
}

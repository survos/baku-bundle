<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Controller;

use Survos\Baku\Baku;
use Survos\Baku\BakuError;
use Survos\BakuBundle\BakuPaths;
use Survos\BakuBundle\SceneCheck;
use Survos\BakuContracts\Request\RenderFrameRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What a session's camera sees, as an image: render.frame through the warm session, written under output_dir and
 * reused for max_age seconds. Any running session's scene can be rendered from here, so outside debug mode it needs
 * survos_baku.camera.role.
 *
 *   /baku/camera/stills-s01.png?camera=purse&frame=24&w=640&h=360&preset=workbench
 */
final class CameraController extends AbstractController
{
    /** @param array{role: string, preset: string, width: int, height: int, max_age: int} $config */
    public function __construct(
        private readonly Baku $baku,
        private readonly BakuPaths $paths,
        private readonly SceneCheck $check,
        #[Autowire('%survos_baku.camera%')] private readonly array $config,
        #[Autowire('%kernel.debug%')] private readonly bool $debug = false,
    ) {
    }

    #[Route('/camera/{session}.{_format}', name: 'survos_baku_camera', requirements: ['session' => '[A-Za-z0-9][A-Za-z0-9._-]{0,63}', '_format' => 'png|jpg'], methods: ['GET'])]
    public function __invoke(Request $request, string $session, string $_format): Response
    {
        if (!$this->debug && !$this->allowed()) {
            throw new AccessDeniedHttpException('Rendering a Baku camera needs '.$this->config['role'].'.');
        }
        $q = $request->query;
        $preset = (string) ($q->get('preset') ?: $this->config['preset']);
        if ('scene' !== $preset) {
            $_format = 'png'; // the preview presets write PNG; file_format applies to preset scene only
        }
        $render = new RenderFrameRequest(
            frame: $q->has('frame') ? $q->getInt('frame') : null,
            camera: $q->get('camera') ?: null,
            preset: $preset,
            width: $q->getInt('w', $this->config['width']),
            height: $q->getInt('h', $this->config['height']),
            samples: $q->has('samples') ? $q->getInt('samples') : null,
            fileFormat: 'scene' === $preset ? ('jpg' === $_format ? 'JPEG' : 'PNG') : null,
        );
        if ([] !== $problems = $this->check->request($session, $render)) {
            throw new BadRequestHttpException(implode(' ', $problems));
        }

        $name = sprintf('%s-%s-%dx%d-%s.%s', preg_replace('/[^A-Za-z0-9._-]+/', '_', $render->camera ?? 'active'),
            $render->frame ?? 'now', $render->width, $render->height, $render->preset, $_format);
        $path = $this->paths->output("camera/$session/$name");
        $fresh = is_file($path) && time() - (int) filemtime($path) < $this->config['max_age'] && null !== $render->frame;
        if (!$fresh) {
            try {
                $this->baku->renderFrame($session, array_filter([
                    'frame' => $render->frame, 'camera' => $render->camera, 'preset' => $render->preset,
                    'width' => $render->width, 'height' => $render->height, 'samples' => $render->samples,
                    'file_format' => $render->fileFormat, 'path' => $path, 'attach' => 'none',
                ], static fn ($v) => null !== $v), 120);
            } catch (BakuError $e) {
                throw new ServiceUnavailableHttpException(5, $e->getMessage(), $e);
            }
        }

        $r = new BinaryFileResponse($path);
        $r->headers->set('Cache-Control', 'private, max-age='.$this->config['max_age']);

        return $r;
    }

    private function allowed(): bool
    {
        try {
            return $this->isGranted($this->config['role']);
        } catch (\LogicException) {
            return false; // no security bundle: debug only
        }
    }
}

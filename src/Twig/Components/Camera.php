<?php

declare(strict_types=1);

namespace Survos\BakuBundle\Twig\Components;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * <twig:baku_camera session="stills-s01" camera="purse" frame="24" />.
 *
 * An <img> of what the camera sees, rendered by the session on request. Leave camera out for the scene's active one,
 * and frame out for the session's current frame (never cached). refresh="2" reloads it every 2 s, for following a
 * session an agent is changing.
 */
#[AsTwigComponent('baku_camera', '@SurvosBaku/components/Camera.html.twig')]
final class Camera
{
    public string $session;
    public ?string $camera = null;
    public ?int $frame = null;
    public ?int $width = null;
    public ?int $height = null;
    public ?string $preset = null;
    public string $format = 'png';
    public ?int $refresh = null;
    public string $alt = '';

    /** @return array<string, string|int> */
    public function query(): array
    {
        return array_filter(['session' => $this->session, '_format' => $this->format, 'camera' => $this->camera,
            'frame' => $this->frame, 'w' => $this->width, 'h' => $this->height, 'preset' => $this->preset],
            static fn ($v) => null !== $v);
    }
}

# survos/baku-bundle

[Baku](https://github.com/anomalyco/baku), the warm headless Blender, in a Symfony app: configuration, output paths,
scene checks, console commands, and a Twig component that shows what a session's camera sees.

```yaml
# config/packages/survos_baku.yaml
survos_baku:
    home: '%env(default::BAKU_HOME)%'          # a self-contained install; empty uses `ba` on PATH and ~/.baku
    output_dir: '%kernel.project_dir%/var/baku'
    camera:
        role: ROLE_ADMIN                       # who may render a camera outside debug mode
        preset: workbench                      # scene, workbench, wireframe, eevee_fast, eevee_full
        width: 640
        height: 360
```

There is no port or token to configure. Each running session has its own socket and token in
`<runtime>/sessions/<name>.json`, which the client reads at call time; the token never leaves the server.

## Services

| Service | What |
|---|---|
| `Survos\Baku\Baku` | Any command, over the socket for running sessions and `ba` for the rest (`survos/baku`). |
| `Survos\Baku\BakuSocket` | Watch, seek, snapshots and playback packs. |
| `BakuPaths` | `output('camera/s1/a.png')`: an absolute path under `output_dir`, its directory made, `..` refused. Baku resolves relative paths against its own directory, so always hand it one of these. |
| `SceneCheck` | `request($session, $dto)` validates a request DTO's `#[Assert]` attributes and the session name; `scene($session, $frames)` runs `scene.validate` and `scene.lint` and flattens them into findings. |

## Commands

```bash
bin/console baku:sessions                       # sessions, state, and whether each has a socket
bin/console baku:call s1 session.info           # one command, JSON out
bin/console baku:watch s1 --limit=10            # one line per change: frame, added/changed/removed, camera
bin/console baku:check s1 --lint=1:48           # exit 1 when the scene fails its checks
```

## The camera component

```twig
<twig:baku_camera session="stills-s01" camera="purse" frame="24" />
<twig:baku_camera session="agent-work" refresh="2" />   {# the current frame, reloaded every 2 s #}
```

It renders an `<img>` pointing at `/baku/camera/{session}.png` (prefix configurable with `route_prefix`), which
calls `render.frame` in the warm session, writes under `output_dir/camera/`, and reuses a still for `max_age` seconds.
That route can render any running session's scene, so outside debug mode it needs `camera.role`.

Planned: a Mercure relay for `session.watch`, so a three.js viewer follows the scene live.

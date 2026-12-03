<?php

namespace GislerCMS\Controller;

use GislerCMS\Helper\FileSystemHelper;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slim\Http\Request;
use Slim\Http\Response;
use Slim\Http\Stream;

/**
 * Class AssetController
 * @package GislerCMS\Controller
 */
class AssetController extends AbstractController
{
    const NAME = 'asset';
    const PATTERN = '/{asset:robots.txt|favicon.ico|assets/.*}';
    const METHODS = ['GET'];

    const HIDDEN_ASSETS = ['robots.txt'];

    const MIME_TYPES = [
        'css' => 'text/css',
        'js' => 'application/javascript'
    ];

    /**
     * @param Request $request
     * @param Response $response
     * @return Response
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function __invoke(Request $request, Response $response): Response
    {
        $asset = $request->getAttribute('route')->getArgument('asset');

        if ($asset == 'robots.txt') {
            return $this->render(
                $request,
                $response->withAddedHeader('Content-Type', 'text/plain'),
                sprintf('assets/%s', $asset)
            );
        }

        $asset = preg_replace('#^assets/#', '', $asset);
        if (!in_array($asset, self::HIDDEN_ASSETS)) {
            $tplPaths = $this->get('settings')['renderer']['template_paths'];
            foreach ($tplPaths as $path) {
                $path = sprintf($path, $this->get('settings')['theme']['name']);
                // only files inside the assets folder of a template path are delivered
                $file = FileSystemHelper::joinInside($path . '/assets', $asset);
                if (!is_null($file) && is_file($file)) {
                    $ext = pathinfo($file)['extension'] ?: '';
                    $ctype = mime_content_type($file);
                    if (isset(self::MIME_TYPES[$ext])) {
                        $ctype = self::MIME_TYPES[$ext];
                    }
                    $str = fopen($file, 'r');
                    return $response
                        ->withHeader('Content-Type', $ctype)
                        ->withBody(new Stream($str));
                }
            }
        }

        return $response->withStatus(404);
    }
}

<?php

namespace GislerCMS\Controller\Admin\Misc\System;

use Exception;
use GislerCMS\Controller\Admin\AbstractController;
use GislerCMS\Helper\MigrationHelper;
use GislerCMS\Helper\SessionHelper;
use GislerCMS\Helper\UpdateHelper;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;
use Slim\Http\Request;
use Slim\Http\Response;

/**
 * Class UpdateController
 * @package GislerCMS\Controller\Admin\Misc\System
 */
class UpdateController extends AbstractController
{
    const NAME = 'admin-misc-system-update';
    const PATTERN = '{admin_route}/misc/system/update';
    const METHODS = ['GET', 'POST'];

    const UPDATE_FOLDER = 'update';

    /**
     * @param Request $request
     * @param Response $response
     * @return Response
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws Exception
     */
    public function __invoke(Request $request, Response $response): Response
    {
        $update = ['type' => 'unavailable'];
        $cnt = SessionHelper::getContainer();
        if ($cnt->offsetExists('update_success')) {
            $cnt->offsetUnset('update_success');
            $update = ['type' => 'updated'];
        } else if ($cnt->offsetExists('update_failed')) {
            $cnt->offsetUnset('update_failed');
            $update = ['type' => 'failed'];
        }

        $rootPath = realpath($this->get('settings')['root_path']);
        $cmsVersion = $this->get('settings')['version'];
        $release = $this->getURLContents(self::API_RELEASE_URL);
        $releaseDev = $this->getURLContents(self::API_DEV_RELEASE_URL);

        $update['current'] = $cmsVersion;
        $update['latest'] = '';
        $update['release_notes'] = '';
        $update['url'] = '';
        $update['filename'] = '';
        $update['dev_latest'] = '';
        $update['dev_release_notes'] = '';
        $update['dev_url'] = '';
        $update['dev_filename'] = '';

        if (!empty($release['tag_name'])) {
            $update['latest'] = $release['tag_name'];
            $update['release_notes'] = preg_replace('/https:\/\/(.*)/i', '<a href="https://${1}" target="_blank">https://${1}</a>', str_replace('**', '', $release['body']));
            foreach ($release['assets'] as $asset) {
                if (empty($update['url']) && $asset['name'] == 'gislercms.zip') {
                    $update['url'] = $asset['browser_download_url'];
                    $update['filename'] = $asset['name'];
                }
            }
        }

        if (!empty($releaseDev['tag_name'])) {
            $update['dev_latest'] = $releaseDev['tag_name'];
            $update['dev_release_notes'] = preg_replace('/https:\/\/(.*)/i', '<a href="https://${1}" target="_blank">https://${1}</a>', str_replace('**', '', $releaseDev['body']));
            foreach ($releaseDev['assets'] as $asset) {
                if (empty($update['dev_url']) && $asset['name'] == 'gislercms.zip') {
                    $update['dev_url'] = $asset['browser_download_url'];
                    $update['dev_filename'] = $asset['name'];
                }
            }
        }

        if ($update['type'] == 'unavailable') {
            if ($cmsVersion === 'dev-latest') {
                $update['type'] = 'usingdev';
            } else if ($update['latest'] != '' && $update['current'] != $update['latest']) {
                $update['type'] = 'newupdate';
            } else if ($update['latest'] != '') {
                $update['type'] = 'uptodate';
            }
        }

        if ($request->isPost() && (!is_null($request->getParsedBodyParam('update')) || !is_null($request->getParsedBodyParam('dev-update')))) {
            $redirect = $this->get('base_url') . $this->get('settings')['global']['admin_route'] . '/misc/system/update';
            $updatePath = sprintf('%s/%s', $rootPath, self::UPDATE_FOLDER);
            $url = is_null($request->getParsedBodyParam('dev-update')) ? $update['url'] : $update['dev_url'];

            // download and check the package first, the installation is only touched once that worked
            try {
                UpdateHelper::download($url, $updatePath);
            } catch (RuntimeException $e) {
                error_log('GislerCMS update failed: ' . $e->getMessage());
                $cnt->offsetSet('update_failed', true);
                return $response->withRedirect($redirect);
            }

            UpdateHelper::install($rootPath, $updatePath);
            $res = MigrationHelper::executeMigrations($this->get('pdo'));
            if ($res['status'] == 'success') {
                $cnt->offsetSet('update_success', true);
            } else {
                $cnt->offsetSet('update_failed', true);
            }

            return $response->withRedirect($redirect);
        }

        return $this->render($request, $response, 'admin/misc/system/update.twig', [
            'update' => $update
        ]);
    }
}

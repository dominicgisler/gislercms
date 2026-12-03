<?php

namespace GislerCMS\Controller\Admin\Api\Stats;

use Exception;
use GislerCMS\Controller\Admin\AbstractController;
use GislerCMS\Model\Session;
use GislerCMS\Model\Visit;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slim\Http\Request;
use Slim\Http\Response;

/**
 * Class SessionsController
 * @package GislerCMS\Controller\Admin\Api\Stats
 */
class SessionsController extends AbstractController
{
    use DataTablesTrait;

    const NAME = 'admin-api-stats-sessions';
    const PATTERN = '{admin_route}/api/stats/sessions[/{id:[0-9]+}]';
    const METHODS = ['GET'];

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
        $id = (int)$request->getAttribute('route')->getArgument('id');
        $stats = [];

        $search = $this->getSearch($request);
        $orderBy = $this->getOrderBy($request, [
            'session_id' => '`s`.`session_id`',
            'created_at' => '`s`.`created_at`',
            'updated_at' => '`s`.`updated_at`',
            'client_id' => '`s`.`fk_client_id`',
            'ip' => '`s`.`ip`',
            'platform' => '`s`.`platform`',
            'browser' => '`s`.`browser`',
            'user_agent' => '`s`.`user_agent`'
        ], 'session_id');
        $limit = $this->getLimit($request);

        $recordsTotal = Session::countAll();
        if ($id > 0) {
            $recordsFiltered = Session::countWhere('`fk_client_id` = ? AND (platform LIKE ? OR browser LIKE ? OR user_agent LIKE ?)', [$id, $search, $search, $search]);
            $sessions = Session::getWhere(sprintf('`fk_client_id` = ? AND (platform LIKE ? OR browser LIKE ? OR user_agent LIKE ?) ORDER BY %s %s', $orderBy, $limit), [$id, $search, $search, $search]);
        } else {
            $recordsFiltered = Session::countWhere('(platform LIKE ? OR browser LIKE ? OR user_agent LIKE ?)', [$search, $search, $search]);
            $sessions = Session::getWhere(sprintf('(platform LIKE ? OR browser LIKE ? OR user_agent LIKE ?) ORDER BY %s %s', $orderBy, $limit), [$search, $search, $search]);
        }

        $adminURL = $this->get('base_url') . $this->get('settings')['global']['admin_route'];
        foreach ($sessions as $session) {
            $time = strtotime($session->getUpdatedAt()) - strtotime($session->getCreatedAt());
            $hours = round($time / 3600);
            $mins = round(($time % 3600) / 60);
            $secs = ($time % 3600 % 60);
            $duration = ($hours < 10 ? '0' . $hours : $hours) . ':' . ($mins < 10 ? '0' . $mins : $mins) . ':' . ($secs < 10 ? '0' . $secs : $secs);

            $stats[] = [
                'session_id' => $session->getSessionId(),
                'created_at' => date('d.m.Y H:i:s', strtotime($session->getCreatedAt())),
                'updated_at' => date('d.m.Y H:i:s', strtotime($session->getUpdatedAt())),
                'client_id' => sprintf('<a href="%s/stats/sessions/%d" class="text-decoration-none">#%d</a>', $adminURL, $session->getClient()->getClientId(), $session->getClient()->getClientId()),
                'ip' => sprintf('<a href="https://ipinfo.io/%s" class="text-decoration-none" target="_blank">%s</a>', $this->escape($session->getIp()), $this->escape($session->getIp())),
                // platform, browser and user agent come from the visitor's request and must not be rendered as HTML
                'platform' => $this->escape($session->getPlatform()),
                'browser' => $this->escape($session->getBrowser()),
                'user_agent' => $this->escape($session->getUserAgent()),
                'duration' => $duration,
                'visits' => sprintf('<a href="%s/stats/visits/%d" class="text-decoration-none">%d</a>', $adminURL, $session->getSessionId(), Visit::countWhere('`fk_session_id` = ?', [$session->getSessionId()]))
            ];
        }

        return $response->withJson([
            'draw' => $this->getDraw($request),
            'data' => $stats,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered
        ]);
    }
}

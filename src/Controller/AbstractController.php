<?php

namespace GislerCMS\Controller;

use Dflydev\FigCookies\FigRequestCookies;
use Dflydev\FigCookies\FigResponseCookies;
use Dflydev\FigCookies\SetCookie;
use Exception;
use GislerCMS\Helper\SessionHelper;
use GislerCMS\Model\Client;
use GislerCMS\Model\Config;
use GislerCMS\Model\DbModel;
use GislerCMS\Model\Module;
use GislerCMS\Model\PageTranslation;
use GislerCMS\Model\Redirect;
use GislerCMS\Model\Session;
use GislerCMS\Model\Visit;
use GislerCMS\Model\Widget;
use GislerCMS\Model\WidgetTranslation;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Container;
use Slim\Http\Request;
use Slim\Http\Response;
use Slim\Route;

/**
 * Class AbstractController
 * @package GislerCMS\Controller
 */
abstract class AbstractController
{
    /**
     * @var Container|ContainerInterface
     */
    private Container|ContainerInterface $container;

    /**
     * @param ContainerInterface|Container $container
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function __construct(ContainerInterface|Container $container)
    {
        if (PHP_SAPI == "cli") {
            exit;
        }
        $this->container = $container;
        DbModel::init($this->get('pdo'));
    }

    /**
     * @param string $var
     * @return mixed
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function get(string $var): mixed
    {
        return $this->container->get($var);
    }

    /**
     * @param Request $request
     * @param ResponseInterface $response
     * @param string $template
     * @param array $data
     * @return Response
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function render(Request $request, ResponseInterface $response, string $template, array $data = []): Response
    {
        /** @var Route $route */
        $route = $request->getAttribute('route');
        $arr = [
            'route' => $route->getName(),
            'widget' => new Widget(),
            'widget_translation' => new WidgetTranslation(),
            'module' => new Module()
        ];
        return $this->get('view')->render(
            $response,
            $template,
            array_merge($arr, $data)
        );
    }

    /**
     * @param Request $request
     * @param Response $response
     * @param PageTranslation $pTrans
     * @return ResponseInterface
     * @throws Exception
     */
    protected function trackPage(Request $request, Response $response, PageTranslation $pTrans): ResponseInterface
    {
        return $this->trackVisit($request, $response, $pTrans, new Redirect());
    }

    /**
     * @param Request $request
     * @param Response $response
     * @param Redirect $redirect
     * @return ResponseInterface
     * @throws Exception
     */
    protected function trackRedirect(Request $request, Response $response, Redirect $redirect): ResponseInterface
    {
        return $this->trackVisit($request, $response, new PageTranslation(), $redirect);
    }

    /**
     * @param Request $request
     * @param Response $response
     * @param PageTranslation $pTrans
     * @param Redirect $redirect
     * @return ResponseInterface
     * @throws Exception
     */
    protected function trackVisit(Request $request, Response $response, PageTranslation $pTrans, Redirect $redirect): ResponseInterface
    {
        $track = Config::getConfig('global', 'enable_tracking');
        if (!$track->getValue()) {
            return $response;
        }

        $cUuid = FigRequestCookies::get($request, 'client', $this->uuidv4())->getValue();
        $sUuid = SessionHelper::getContainer()->offsetGet('session_uuid') ?: $this->uuidv4();

        $client = Client::getClient($cUuid);
        $client->setUuid($cUuid);
        $response = FigResponseCookies::set(
            $response,
            SetCookie::create('client')
                ->withValue($cUuid)
                ->withExpires(strtotime('+1 year'))
                ->withPath('/')
                ->withHttpOnly()
        );

        $session = Session::getSession($sUuid);
        $session->setUuid($sUuid);
        SessionHelper::getContainer()->offsetSet('session_uuid', $sUuid);

        $browserData = parse_user_agent();
        $session->setPlatform($browserData['platform'] ?: '');
        $session->setBrowser($browserData['browser'] ?: '');
        $session->setUserAgent($_SERVER['HTTP_USER_AGENT'] ?: '');

        $ip = $_SERVER['REMOTE_ADDR'];
        $ip = preg_replace('/[0-9]+\z/', '0', $ip);
        $session->setIp($ip);

        $client = $client->save();
        if ($client->getClientId() > 0) {
            $session->setClient($client);
            $session = $session->save();
        }

        $visit = new Visit();
        $visit->setPageTranslation($pTrans);
        $visit->setRedirect($redirect);
        $visit->setArguments($request->getAttribute('arguments') ?: '');
        $visit->setSession($session);
        $visit->save();

        return $response;
    }

    /**
     * @return string
     * @throws Exception
     */
    private function uuidv4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * @param Request $request
     * @param Response $response
     * @param PageTranslation $page
     * @param string $reqName
     * @return Response
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws Exception
     */
    protected function renderPage(Request $request, Response $response, PageTranslation $page, string $reqName = ''): Response
    {
        if (!$page->isPublic()) {
            // the error page itself is disabled, so it must not be checked with isPublic()
            $page = PageTranslation::getDefaultByName('error-404');
            $response = $response->withStatus(404);
            $arguments = $reqName;
        } else {
            $arguments = str_replace([$page->getName() . '/', $page->getName()], '', $reqName);
        }

        $request = $request->withAttribute('arguments', $arguments);

        $response = $this->trackPage($request, $response, $page);

        $page->replaceWidgets();
        $page->replaceModules($request, $this->get('view'));
        $page->replacePosts($request, $this->get('view'));

        $translations = [];
        if (empty($arguments)) {
            foreach (PageTranslation::getPageTranslations($page->getPage()) as $translation) {
                if ($translation->isEnabled()) {
                    $translations[$translation->getLanguage()->getLocale()] = $translation;
                }
            }
            $default = $page->getPage()->getLanguage()->getLocale();
            if (isset($translations[$default])) {
                $translations['x-default'] = $translations[$default];
            }
        }

        return $this->render($request, $response, 'layout.twig', ['page' => $page, 'translations' => $translations]);
    }
}

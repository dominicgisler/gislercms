<?php

namespace GislerCMS\Controller\Module;

use GislerCMS\Controller\Admin\Module\Manage\AbstractController;
use GislerCMS\Model\Module;
use Slim\Http\Request;
use Slim\Views\Twig;
use Twig\Error\LoaderError;

/**
 * Class AbstractModuleController
 * @package GislerCMS\Controller\Module
 */
abstract class AbstractModuleController
{
    /**
     * @var array
     */
    protected array $config = [];

    /**
     * @var Twig
     */
    protected Twig $view;

    /**
     * @var Module
     */
    protected Module $module;

    /**
     * @var array
     */
    protected static array $exampleConfig = [];

    /**
     * @var string
     */
    protected static string $manageController = AbstractController::class;

    /**
     * @param array $config
     * @param Twig $view
     * @param Module $module
     */
    public function __construct(array $config, Twig $view, Module $module = new Module())
    {
        $this->config = $config;
        $this->view = $view;
        $this->module = $module;
    }

    /**
     * @param Request $request
     * @return string
     * @throws LoaderError
     */
    public function execute(Request $request): string
    {
        if ($request->isPost()) {
            return $this->onPost($request);
        } else {
            return $this->onGet($request);
        }
    }

    /**
     * Method called on GET-Request
     *
     * @param Request $request
     * @return string
     * @throws LoaderError
     */
    public function onGet(Request $request): string
    {
        return $this->view->fetch('module/not-implemented.twig');
    }

    /**
     * Method called on POST-Request
     *
     * @param Request $request
     * @return string
     * @throws LoaderError
     */
    public function onPost(Request $request): string
    {
        return self::onGet($request);
    }

    /**
     * @return array
     */
    public static function getExampleConfig(): array
    {
        return static::$exampleConfig;
    }

    /**
     * @return string
     */
    public static function getManageController(): string
    {
        return static::$manageController;
    }
}

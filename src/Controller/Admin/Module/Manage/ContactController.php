<?php

namespace GislerCMS\Controller\Admin\Module\Manage;

use Exception;
use GislerCMS\Controller\Module\ContactModuleController;
use GislerCMS\Helper\SessionHelper;
use GislerCMS\Model\Module;
use Slim\Http\Request;

/**
 * Class ContactController
 * @package GislerCMS\Admin\Module\Manage
 */
class ContactController extends AbstractController
{
    /**
     * @param Module $mod
     * @param Request $request
     * @return string
     * @throws Exception
     */
    public function manage(Module $mod, Request $request): string
    {
        // also saves the config, so this has to be done before reading it
        $form = parent::manage($mod, $request);

        $msg = false;
        $cnt = SessionHelper::getContainer();
        if ($cnt->offsetExists('contact_message')) {
            $msg = $cnt->offsetGet('contact_message');
            $cnt->offsetUnset('contact_message');
        }

        $config = json_decode($mod->getConfig(), true);
        $config = is_array($config) ? $config : [];

        return $form . $this->view->fetch('admin/module/manage/contact-messages.twig', [
            'module' => $mod,
            'message' => $msg,
            'storage_enabled' => ContactModuleController::isStorageEnabled($config),
            'retention_days' => ContactModuleController::getRetentionDays($config)
        ]);
    }
}

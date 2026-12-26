<?php

namespace GislerCMS\Controller\Admin\Module;

use Exception;
use GislerCMS\Controller\Admin\AbstractController;
use GislerCMS\Helper\SessionHelper;
use GislerCMS\Model\ContactMessage;
use GislerCMS\Model\Module;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slim\Http\Request;
use Slim\Http\Response;

/**
 * Shows and deletes a stored message of a contact module
 *
 * @package GislerCMS\Controller\Admin\Module
 */
class ContactMessageController extends AbstractController
{
    const NAME = 'admin-module-contact-message';
    const PATTERN = '{admin_route}/module/{module_id:[0-9]+}/message/{id:[0-9]+}';
    const METHODS = ['GET', 'POST'];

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
        $route = $request->getAttribute('route');
        $moduleId = (int)$route->getArgument('module_id');
        $moduleURL = $this->get('base_url') . $this->get('settings')['global']['admin_route'] . '/module/' . $moduleId;
        $cnt = SessionHelper::getContainer();

        $message = ContactMessage::getObjectWhere(
            '`contact_message_id` = ? AND `fk_module_id` = ?',
            [(int)$route->getArgument('id'), $moduleId]
        );
        if ($message->getContactMessageId() === 0) {
            $cnt->offsetSet('contact_message', 'not_found');
            return $response->withRedirect($moduleURL . '#messages');
        }

        if ($request->isPost()) {
            if (!is_null($request->getParsedBodyParam('delete'))) {
                $cnt->offsetSet('contact_message', $message->delete() ? 'delete_success' : 'delete_error');
            }
            return $response->withRedirect($moduleURL . '#messages');
        }

        if (!$message->isRead()) {
            $message->setRead(true);
            $message->save();
        }

        return $this->render($request, $response, 'admin/module/contact-message.twig', [
            'module' => Module::get($moduleId),
            'contact_message' => $message
        ]);
    }
}

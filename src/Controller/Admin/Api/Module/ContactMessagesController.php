<?php

namespace GislerCMS\Controller\Admin\Api\Module;

use Exception;
use GislerCMS\Controller\Admin\AbstractController;
use GislerCMS\Controller\Admin\Api\Stats\DataTablesTrait;
use GislerCMS\Model\ContactMessage;
use GislerCMS\TwigExtension\TwigTrans;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slim\Http\Request;
use Slim\Http\Response;

/**
 * Lists the stored messages of a contact module for DataTables
 *
 * @package GislerCMS\Controller\Admin\Api\Module
 */
class ContactMessagesController extends AbstractController
{
    use DataTablesTrait;

    const NAME = 'admin-api-module-contact-messages';
    const PATTERN = '{admin_route}/api/module/{id:[0-9]+}/message';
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
        $this->setTrans();
        $trans = new TwigTrans();

        $moduleId = (int)$request->getAttribute('route')->getArgument('id');
        $orderBy = $this->getOrderBy($request, [
            'created_at' => '`created_at`',
            'is_read' => '`is_read`',
            'email_sent' => '`email_sent`'
        ], 'created_at');

        $count = ContactMessage::countWhere('`fk_module_id` = ?', [$moduleId]);
        // the id keeps the order stable for messages with equal values, the newest is first
        $messages = ContactMessage::getWhere(
            sprintf('`fk_module_id` = ? ORDER BY %s, `contact_message_id` DESC %s', $orderBy, $this->getLimit($request)),
            [$moduleId]
        );

        $moduleURL = $this->get('base_url') . $this->get('settings')['global']['admin_route'] . '/module/' . $moduleId;
        $data = [];
        foreach ($messages as $message) {
            $url = $this->escape($moduleURL . '/message/' . $message->getContactMessageId());
            $data[] = [
                'DT_RowClass' => $message->isRead() ? '' : 'fw-bold',
                'created_at' => sprintf('<a href="%s" class="text-decoration-none">%s</a>', $url, date('d.m.Y H:i:s', strtotime($message->getCreatedAt()))),
                // the preview was entered by a visitor and must not be rendered as HTML
                'preview' => $this->escape($message->getPreview()),
                'is_read' => $message->isRead()
                    ? sprintf('<span class="badge bg-secondary">%s</span>', $this->escape($trans->trans('Gelesen')))
                    : sprintf('<span class="badge bg-primary">%s</span>', $this->escape($trans->trans('Ungelesen'))),
                'email_sent' => $message->isEmailSent()
                    ? sprintf('<span class="badge bg-success">%s</span>', $this->escape($trans->trans('Gesendet')))
                    : sprintf('<span class="badge bg-danger">%s</span>', $this->escape($trans->trans('Nicht gesendet'))),
                'actions' => sprintf(
                    '<a href="#" class="text-danger" title="%s" data-bs-toggle="modal" data-bs-target="#confirmDeleteMessage" data-url="%s" onclick="$(\'#deleteMessageForm\').attr(\'action\', this.dataset.url);"><i class="fa fa-trash"></i></a>',
                    $this->escape($trans->trans('Nachricht löschen')),
                    $url
                )
            ];
        }

        return $response->withJson([
            'draw' => $this->getDraw($request),
            'data' => $data,
            'recordsTotal' => $count,
            'recordsFiltered' => $count
        ]);
    }
}

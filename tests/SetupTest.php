<?php

use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverBy;
use GislerCMS\Controller\Module\ContactModuleController;
use PHPUnit\Framework\Attributes\Depends;
use Symfony\Component\Panther\Client;

require_once __DIR__ . '/AbstractTestCase.php';

final class SetupTest extends AbstractTestCase
{
    /**
     * @return Client
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    public function testCanSetup(): Client
    {
        $client = $this->getClient();
        $crawler = $client->request('GET', $this->url . '/admin/setup');

        $this->assertEquals('Setup - GislerCMS', $client->getTitle());

        $crawler->findElement(WebDriverBy::cssSelector('input[name=db_host]'))->clear()->sendKeys('mariadb-test');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=db_database]'))->clear()->sendKeys('gcms_data');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=db_user]'))->clear()->sendKeys('gcms_user');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=db_password]'))->clear()->sendKeys('gcms_pass');

        $crawler->findElement(WebDriverBy::className('btn-primary'))->click();
        $crawler = $client->waitForVisibility('button[type=submit]');

        $crawler->findElement(WebDriverBy::cssSelector('input[name=user_username]'))->clear()->sendKeys('admin');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=user_firstname]'))->clear()->sendKeys('Admin');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=user_lastname]'))->clear()->sendKeys('User');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=user_email]'))->clear()->sendKeys('info@example.com');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=user_password]'))->clear()->sendKeys('admin');

        $crawler->findElement(WebDriverBy::cssSelector('button[type=submit]'))->click();

        $crawler = $client->waitForVisibility('div.alert');
        $this->assertStringContainsString('Setup successful', $crawler->findElement(WebDriverBy::cssSelector('div.alert'))->getText());

        return $client;
    }

    /**
     * @param Client $client
     * @return void
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    #[Depends('testCanSetup')]
    public function testCanReadPage(Client $client): void
    {
        $client->request('GET', $this->url);

        $crawler = $client->waitForVisibility('div.container');
        $this->assertEquals('Home', $client->getTitle());
        $this->assertEquals('Welcome to your Website!', $crawler->findElement(WebDriverBy::cssSelector('main h1'))->getText());
        $this->assertStringContainsString('Lorem ipsum dolor sit amet', $crawler->findElement(WebDriverBy::cssSelector('main'))->getText());
    }

    /**
     * @param Client $client
     * @return Client
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    #[Depends('testCanSetup')]
    public function testCanLogin(Client $client): Client
    {
        $client->request('GET', $this->url . '/admin');

        $crawler = $client->waitForVisibility('form.form-signin');
        $this->assertEquals('Login - GislerCMS', $client->getTitle());

        $crawler->findElement(WebDriverBy::cssSelector('input[name=username]'))->clear()->sendKeys('admin');
        $crawler->findElement(WebDriverBy::cssSelector('input[name=password]'))->clear()->sendKeys('admin');
        $crawler->findElement(WebDriverBy::cssSelector('button[type=submit]'))->click();

        $crawler = $client->waitForVisibility('.container-fluid');
        $this->assertEquals('Dashboard - GislerCMS', $client->getTitle());
        $this->assertEquals('Dashboard', $crawler->findElement(WebDriverBy::cssSelector('main h1'))->getText());

        return $client;
    }

    /**
     * The mail server of the module is not reachable, so every email fails
     *
     * @param Client $client
     * @return void
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    #[Depends('testCanLogin')]
    public function testContactMessagesAreStored(Client $client): void
    {
        $pdo = new PDO('mysql:host=mariadb-test;dbname=gcms_data;charset=utf8mb4', 'gcms_user', 'gcms_pass');
        $count = fn(string $where = '1') => (int)$pdo->query('SELECT COUNT(*) FROM `cms__contact_message` WHERE ' . $where)->fetchColumn();

        // a config from before messages could be stored
        $config = ContactModuleController::getExampleConfig();
        unset($config['storage'], $config['elements']['recaptcha']);
        $config['mailer'] = ['smtp' => true, 'host' => '127.0.0.1', 'port' => 1, 'smtpauth' => false, 'username' => '', 'password' => '', 'smtpsecure' => ''];
        $pdo->prepare("INSERT INTO `cms__module` (`name`, `controller`, `config`) VALUES ('contact', 'ContactModuleController', ?)")
            ->execute([json_encode($config)]);
        $moduleId = (int)$pdo->lastInsertId();
        $pdo->exec("UPDATE `cms__page_translation` SET `content` = CONCAT(`content`, '<pre class=\"module\">contact</pre>')");

        $this->submitContactForm($client);
        $client->waitForVisibility('main .alert-danger');
        $this->assertSame(0, $count());

        // DataTables shows a browser alert if the request fails, which stops the test here
        $moduleUrl = $this->url . '/admin/module/' . $moduleId;
        $client->request('GET', $moduleUrl);
        $client->waitForElementToContain('#contact-messages tbody', 'No data available in table');

        $config['storage'] = ['enable' => true, 'retention_days' => 30];
        $pdo->prepare('UPDATE `cms__module` SET `config` = ? WHERE `module_id` = ?')->execute([json_encode($config), $moduleId]);
        foreach ([29, 31] as $days) {
            $pdo->exec("INSERT INTO `cms__contact_message` (`fk_module_id`, `input`, `created_at`) VALUES ($moduleId, '[]', NOW() - INTERVAL $days DAY)");
        }

        // the visitor sees the success message, because the request is not lost
        $this->submitContactForm($client);
        $client->waitForVisibility('main .alert-success');
        $this->assertSame(2, $count());
        $this->assertSame(1, $count('`email_sent` = 0 AND `is_read` = 0 AND `created_at` > NOW() - INTERVAL 1 DAY'));

        // later changes of the form do not affect stored messages
        $config['elements']['message']['label'] = 'Changed label';
        $pdo->prepare('UPDATE `cms__module` SET `config` = ? WHERE `module_id` = ?')->execute([json_encode($config), $moduleId]);

        // the newest message is on top
        $client->request('GET', $moduleUrl);
        $crawler = $client->waitForVisibility('#contact-messages tbody .badge');
        $row = $crawler->findElement(WebDriverBy::cssSelector('#contact-messages tbody tr:first-child'));
        $this->assertStringContainsString('Erika <b>Muster</b>', $row->getText());
        $this->assertCount(1, $row->findElements(WebDriverBy::cssSelector('.bg-danger')));
        $this->assertStringContainsString('fw-bold', $row->getAttribute('class'));
        $messageUrl = $row->findElement(WebDriverBy::cssSelector('a'))->getAttribute('href');

        $client->request('GET', $messageUrl);
        $crawler = $client->waitForVisibility('#contact-message-fields');
        $text = $crawler->findElement(WebDriverBy::cssSelector('#contact-message-fields'))->getText();
        foreach (['Name Erika <b>Muster</b>', 'E-Mail erika@example.com', 'Dropdooown Auswahl 2', 'Nachricht Grüsse aus Bern 👋'] as $field) {
            $this->assertStringContainsString($field, $text);
        }
        $this->assertStringNotContainsString('Ein Zwischentitel', $text);
        $this->assertSame(1, $count('`is_read` = 1'));

        // nothing is deleted without the confirmation
        $client->request('GET', $moduleUrl);
        $client->waitForVisibility('#contact-messages tbody .badge');
        $client->executeScript('document.querySelector("#contact-messages tbody tr:first-child .text-danger").click();');
        $crawler = $client->waitForVisibility('#confirmDeleteMessage button[name=delete]');
        $this->assertSame(2, $count());
        $crawler->findElement(WebDriverBy::cssSelector('#confirmDeleteMessage button[name=delete]'))->click();
        $client->waitForVisibility('main .alert-success');
        $this->assertSame(1, $count());
        $this->assertSame(0, $count('`is_read` = 1'));

        // the messages are deleted together with the module
        $client->executeScript('document.querySelector("[data-bs-target=\'#confirmDelete\']").click();');
        $crawler = $client->waitForVisibility('#confirmDelete button[name=delete]');
        $crawler->findElement(WebDriverBy::cssSelector('#confirmDelete button[name=delete]'))->click();
        $client->waitForVisibility('main .alert-success');
        $this->assertSame(0, $count());
    }

    /**
     * @param Client $client
     * @return void
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    private function submitContactForm(Client $client): void
    {
        $client->request('GET', $this->url);
        $crawler = $client->waitForVisibility('form [name=message]');
        $crawler->findElement(WebDriverBy::cssSelector('[name=name]'))->sendKeys('Erika <b>Muster</b>');
        $crawler->findElement(WebDriverBy::cssSelector('[name=email]'))->sendKeys('erika@example.com');
        // chromedriver cannot type emojis
        $client->executeScript('
            document.querySelector("[name=dropdown]").value = "drop2";
            document.querySelector("[name=message]").value = "Grüsse aus Bern 👋";
            document.querySelector("[name=send]").click();
        ');
    }

    /**
     * @param Client $client
     * @return void
     * @throws NoSuchElementException
     * @throws TimeoutException
     */
    #[Depends('testCanLogin')]
    public function testDashboardShowsCharts(Client $client): void
    {
        $client->request('GET', $this->url . '/admin');
        $client->waitForVisibility('#year-tab');
        $client->executeScript('window.jsErrors = []; window.addEventListener("error", e => window.jsErrors.push(e.message));');

        // the second round opens tabs that already have a chart
        foreach (['year', 'month', 'day', 'hour', 'year', 'month'] as $tab) {
            $client->executeScript('document.getElementById(arguments[0]).click();', [$tab . '-tab']);
            $client->waitForVisibility('#' . $tab . '-tab-content canvas');
            $datasets = $client->executeScript(
                'const chart = Chart.getChart(document.querySelector(arguments[0])); return chart ? chart.data.datasets.length : 0;',
                ['#' . $tab . '-tab-content canvas']
            );
            $this->assertSame(3, $datasets, $tab);
        }
        $this->assertSame([], $client->executeScript('return window.jsErrors;'));

        // without this, chromedriver is stopped before the client and PHPUnit ends with a fatal error
        $client->quit();
    }
}

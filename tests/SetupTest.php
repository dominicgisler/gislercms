<?php

use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverBy;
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
     * @param Client $client
     * @return void
     */
    #[Depends('testCanLogin')]
    public function testDashboardShowsCharts(Client $client): void
    {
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

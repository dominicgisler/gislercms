<?php

use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;

abstract class AbstractTestCase extends TestCase
{
    protected string $url = 'http://gislercms';

    /**
     * @return Client
     */
    protected function getClient(): Client
    {
        return Client::createChromeClient(null, [
            '--no-sandbox',
            '--headless',
            '--disable-dev-shm-usage',
            // turns off the smooth scrolling of bootstrap, clicks fail while the page is still scrolling
            '--force-prefers-reduced-motion'
        ]);
    }
}

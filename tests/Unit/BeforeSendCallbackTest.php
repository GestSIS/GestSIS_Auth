<?php

namespace Tests\Unit;

use App\Sentry\BeforeSendCallback;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;

class BeforeSendCallbackTest extends TestCase
{
    public function testStackFrameArgumentsAreSanitized(): void
    {
        $connection = new Frame('createConnection', 'Connector.php', 1, null, null, ['config' => ['host' => 'db', 'password' => 'secret']]);
        $refresh = new Frame('refresh', 'AuthSession.php', 1, null, null, ['presentedToken' => 'secret']);
        $exception = new ExceptionDataBag(new \RuntimeException('erreur'), new Stacktrace([$connection, $refresh]));
        $event = Event::createEvent();
        $event->setExceptions([$exception]);

        BeforeSendCallback::beforeSend($event);

        $this->assertSame(['config' => ['host' => 'db', 'password' => '[Filtered]']], $connection->getVars());
        $this->assertSame(['presentedToken' => '[Filtered]'], $refresh->getVars());
    }
}

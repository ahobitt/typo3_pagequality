<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\SearchConsole\CredentialsLoader;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CredentialsLoaderTest extends UnitTestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/uepq-credentials-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/public', 0700, true);
        mkdir($this->directory . '/private', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach ([...glob($this->directory . '/*/*') ?: []] as $file) {
            unlink($file);
        }
        @rmdir($this->directory . '/public');
        @rmdir($this->directory . '/private');
        @rmdir($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function aServiceAccountKeyIsLoaded(): void
    {
        $credentials = $this->loader()->loadFromFile($this->write('private/key.json', $this->key()), $this->directory . '/public');

        self::assertSame('pagequality@example.iam.gserviceaccount.com', $credentials->clientEmail);
    }

    /**
     * A key below the web root can be downloaded by anyone who guesses its
     * name.
     */
    #[Test]
    public function aKeyInsideTheWebRootIsRefused(): void
    {
        self::assertSame(1758300003, $this->failureCode(fn() => $this->loader()->loadFromFile(
            $this->write('public/key.json', $this->key()),
            $this->directory . '/public',
        )));
    }

    #[Test]
    public function anOAuthUserKeyIsRefused(): void
    {
        self::assertSame(1758300005, $this->failureCode(fn() => $this->loader()->loadFromFile(
            $this->write('private/user.json', ['type' => 'authorized_user', 'client_id' => 'x']),
        )));
    }

    #[Test]
    public function aMissingFileIsReportedWithoutGuessing(): void
    {
        self::assertSame(1758300002, $this->failureCode(fn() => $this->loader()->loadFromFile($this->directory . '/nope.json')));
    }

    /**
     * @return array<string, string>
     */
    private function key(): array
    {
        return [
            'type' => 'service_account',
            'client_email' => 'pagequality@example.iam.gserviceaccount.com',
            // Structure only; this test never signs anything. Deliberately
            // without PEM armour: secret scanners flag the armour line alone,
            // whatever follows it.
            'private_key' => 'test placeholder, not a real PRIVATE KEY',
        ];
    }

    /**
     * @param array<string, string> $content
     */
    private function write(string $name, array $content): string
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, json_encode($content));

        return $path;
    }

    private function loader(): CredentialsLoader
    {
        return (new \ReflectionClass(CredentialsLoader::class))->newInstanceWithoutConstructor();
    }

    private function failureCode(callable $callback): int
    {
        try {
            $callback();
        } catch (AnalyticsRequestFailedException $exception) {
            return $exception->getCode();
        }

        return 0;
    }
}

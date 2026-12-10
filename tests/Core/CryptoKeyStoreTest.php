<?php
declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\CryptoKeyStore;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for the Windows path handling fixed in CryptoKeyStore:
 * an infinite ancestor loop and mixed separators used to hang the login.
 * Only rejection paths are exercised here (they never touch the filesystem).
 */
final class CryptoKeyStoreTest extends TestCase
{
    public function testRelativeConfiguredDirIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ruta absoluta');

        CryptoKeyStore::load(APPROOT, [APPROOT], 'storage/keys');
    }

    public function testConfiguredDirInsidePublicRootIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fuera del directorio público');

        CryptoKeyStore::load(
            APPROOT,
            [APPROOT],
            APPROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'keys-extra'
        );
    }
}

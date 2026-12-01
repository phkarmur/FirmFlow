<?php

namespace Tests\Unit;

use App\Services\PanEncryption;
use Tests\TestCase;

final class PanEncryptionTest extends TestCase
{
    public function test_legacy_ciphertext_and_blind_index_are_compatible(): void
    {
        config(['firmflow.pan_key' => 'firmflow-test-vector']);
        $service = new PanEncryption;
        $legacy = 'AAECAwQFBgcICQoLim6Ty1xWvtOwyp-Hy6Fp6tcA4bM32zLqMqc=';

        $this->assertSame('ABCDE1234F', $service->decrypt($legacy));
        $this->assertSame(
            'ff863a3c7baf0db714c6c9e3d59298d7ce153c285040017accd952afc3c7d01f',
            $service->blindIndex(' abcde1234f '),
        );
        $this->assertSame('XXXXX1234X', $service->mask('ABCDE1234F'));

        $ciphertext = $service->encrypt(' abcde1234f ');
        $this->assertSame('ABCDE1234F', $service->decrypt($ciphertext));
        $this->assertNotSame($ciphertext, $service->encrypt('ABCDE1234F'));
        $this->assertSame('', $service->decrypt(substr_replace($legacy, 'B', 0, 1)));
        $this->assertSame('', $service->decrypt('bad ciphertext'));
    }
}

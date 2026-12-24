<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * `retry_after` antrean harus lebih besar dari `timeout` tugas terpanjang. Bila lebih kecil, pekerja lain mengambil tugas
 * yang masih berjalan dan mengerjakannya dua kali.
 */
it('retry_after bawaan lebih besar dari timeout tugas terpanjang', function (): void {
    $aplikasi = dirname(__DIR__, 3);
    $terpanjang = 0;

    foreach (Finder::create()->files()->in("{$aplikasi}/app")->name('*Tugas.php') as $berkas) {
        if (preg_match('/public int \$timeout = (\d+);/', $berkas->getContents(), $cocok) === 1) {
            $terpanjang = max($terpanjang, (int) $cocok[1]);
        }
    }

    preg_match_all("/env\('(DB|REDIS)_QUEUE_RETRY_AFTER', (\d+)\)/", (string) file_get_contents("{$aplikasi}/config/queue.php"), $bawaan);

    expect($terpanjang)->toBeGreaterThan(0)->and($bawaan[2])->toHaveCount(2)
        ->and(min(array_map('intval', $bawaan[2])))->toBeGreaterThan($terpanjang);
});

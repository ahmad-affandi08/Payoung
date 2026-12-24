<?php

declare(strict_types=1);

namespace App\Http\Perantara;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `throttle` aplikasi. Bawaan Laravel memberi SATU penghitung per pengguna (atau per IP tamu) untuk semua rute
 * `throttle:N,M`, sehingga memuat 20 gambar menu toko online menghabiskan jatah tombol Pesan. Di sini nama rute menjadi
 * awalan kunci: tiap rute punya penghitungnya sendiri. Limiter bernama (`throttle:pos-60`) diteruskan apa adanya.
 */
final class BatasPermintaanPerRute extends ThrottleRequests
{
    /**
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @param  string  $prefix
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response
    {
        if (! is_numeric($maxAttempts)) {
            return func_num_args() === 3
                ? parent::handle($request, $next, $maxAttempts)
                : parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
        }

        $rute = $request->route();
        $penanda = $rute instanceof Route ? ($rute->getName() ?? implode('|', $rute->methods()).' '.$rute->uri()) : '';

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix.$penanda.'|');
    }
}

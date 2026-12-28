/**
 * Gerai kopi di atas kartu shift bila titik lokasi toko belum diatur, jadi peta tidak bisa ditampilkan (D-459). Dekoratif.
 * Warna langit mengikuti waktu: pagi apricot, siang/sore hijau lembut, malam gelap.
 */
export default function GambarToko({ malam, siang }: { malam: boolean; siang: boolean }) {
    const langit = malam ? 'fill-brand-gelap' : siang ? 'fill-brand/35' : 'fill-aksen-lembut';
    const kota = malam ? 'fill-brand/70' : siang ? 'fill-brand/25' : 'fill-aksen/45';

    return (
        <svg viewBox="0 0 360 132" preserveAspectRatio="xMaxYMax slice" aria-hidden="true" className="size-full">
            <rect width="360" height="132" className="fill-permukaan" />
            <rect width="360" height="132" className={langit} />
            <circle cx="336" cy="32" r="15" className={malam ? 'fill-aksen-lembut' : 'fill-aksen'} />
            <path d="M0 112V84h40V70h30v20h26V62h40v28h34V76h38v18h30V68h36v26h28V80h40v14h18v24H0Z" className={kota} />
            <rect y="114" width="360" height="20" className="fill-brand" />
            <g transform="translate(62 17) scale(0.85)">
                <rect x="210" y="50" width="112" height="64" className={malam ? 'fill-brand' : 'fill-permukaan'} />
                <rect x="206" y="30" width="120" height="20" rx="4" className="fill-brand-gelap" />
                <rect x="222" y="37" width="50" height="6" rx="3" className="fill-aksen" />
                <rect x="278" y="37" width="26" height="6" rx="3" className="fill-brand-lembut-sorot" />
                <rect
                    x="220"
                    y="76"
                    width="54"
                    height="38"
                    rx="2"
                    className={malam ? 'fill-aksen-lembut' : 'fill-brand-lembut-sorot'}
                />
                <path d="M220 100h54v14h-54Z" className="fill-brand/60" />
                <rect x="230" y="92" width="8" height="8" rx="1.5" className="fill-permukaan" />
                <rect x="243" y="88" width="9" height="12" rx="2" className="fill-brand-gelap" />
                <rect x="257" y="92" width="8" height="8" rx="1.5" className="fill-aksen" />
                <rect x="283" y="74" width="28" height="40" rx="2" className={malam ? 'fill-aksen' : 'fill-brand'} />
                <circle cx="288" cy="96" r="2" className={malam ? 'fill-brand-gelap' : 'fill-aksen'} />
                {Array.from({ length: 8 }, (_, i) => (
                    <path
                        key={i}
                        d={`M${String(206 + i * 15)} 48h15l${String((i - 3) * 1.3 + 1)} 22a7.5 7.5 0 0 1-15 0Z`}
                        className={i % 2 === 0 ? 'fill-aksen' : 'fill-permukaan'}
                    />
                ))}
                <circle cx="338" cy="90" r="12" className="fill-brand/80" />
                <rect x="332" y="102" width="12" height="12" rx="2" className="fill-aksen" />
            </g>
        </svg>
    );
}

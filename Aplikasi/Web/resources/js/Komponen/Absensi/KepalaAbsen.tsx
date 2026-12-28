import type { ReactNode } from 'react';

import MotifPayung from '@/Komponen/Absensi/MotifPayung';
import { cn } from '@/Komponen/Ui/utils';

/** Kepala berwarna merek bermotif payung di setiap tab halaman Absen (D-459). */
export default function KepalaAbsen({ className, children }: { className?: string; children: ReactNode }) {
    return (
        <header className="relative overflow-hidden bg-brand text-permukaan">
            <MotifPayung className="-top-32 -right-32 size-96 opacity-10" />
            <div className={cn('relative mx-auto flex w-full max-w-md flex-col gap-4 px-5 pt-6 pb-5', className)}>
                {children}
            </div>
        </header>
    );
}

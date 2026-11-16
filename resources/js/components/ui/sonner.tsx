import { useEffect, useState } from 'react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

/** Tema toast mengikuti kelas "dark" di <html> yang diatur hooks/use-appearance. */
function useTemaHalaman(): 'light' | 'dark' {
    const baca = (): 'light' | 'dark' => (document.documentElement.classList.contains('dark') ? 'dark' : 'light');
    const [tema, setTema] = useState(baca);

    useEffect(() => {
        const pengamat = new MutationObserver(() => setTema(baca()));
        pengamat.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

        return () => pengamat.disconnect();
    }, []);

    return tema;
}

export function Toaster(props: ToasterProps) {
    const tema = useTemaHalaman();

    return (
        <Sonner
            theme={tema}
            position="top-right"
            richColors
            closeButton
            className="toaster group"
            toastOptions={{ classNames: { title: 'font-medium', description: 'text-sm' } }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

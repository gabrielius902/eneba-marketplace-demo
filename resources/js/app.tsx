import { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router';
import { checkHealth } from './health';
import '../css/app.css';
import Storefront from './Storefront';

function StatusPage() {
    const [message, setMessage] = useState('Checking connection…');

    useEffect(() => {
        const controller = new AbortController();
        checkHealth(controller.signal)
            .catch(() => false)
            .then(ok => {
                if (!controller.signal.aborted) {
                    setMessage(ok ? 'API and database connected' : 'Service unavailable');
                }
            });
        return () => controller.abort();
    }, []);

    return (
        <main className="grid min-h-screen place-items-center bg-[#32106b] text-white">
            <section className="p-8">
                <p className="text-sm font-bold tracking-widest text-[#63f6ca]">DEVELOPMENT</p>
                <h1 className="my-4 text-4xl font-bold">Game marketplace</h1>
                <p role="status">{message}</p>
            </section>
        </main>
    );
}

createRoot(document.getElementById('root')!).render(
    <BrowserRouter>
        <Routes>
            <Route path="/*" element={<Storefront />} />
            <Route path="/system/status" element={<StatusPage />} />
        </Routes>
    </BrowserRouter>,
);

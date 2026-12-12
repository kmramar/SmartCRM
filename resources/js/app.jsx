import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import 'bootstrap/dist/css/bootstrap.min.css';
import '../css/app.css';
import './bootstrap';
import HelpChatbot from './components/chatbot/HelpChatbot';

const pages = import.meta.glob('./pages/**/*.jsx', { eager: true });

createInertiaApp({
    title: (title) => (title ? `${title} - SmartCRM` : 'SmartCRM'),
    resolve: (name) => {
        const page = pages[`./pages/${name}.jsx`];

        if (!page) {
            throw new Error(`Inertia page "${name}" was not found.`);
        }

        return page;
    },
    setup({ el, App, props }) {
        const initialAuthUser = props.initialPage?.props?.authUser
            ?? props.page?.props?.authUser
            ?? null;

        createRoot(el).render(
            <>
                <App {...props} />
                <HelpChatbot initialAuthUser={initialAuthUser} />
            </>,
        );
    },
});

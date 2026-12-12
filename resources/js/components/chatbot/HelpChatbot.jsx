import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import Icon from '../dashboard/Icon';
import { FALLBACK_MESSAGE, FAQ_ENTRIES, WELCOME_MESSAGE, findAnswer } from './helpChatbotFaq';
import '../../../css/help-chatbot.css';

const SUGGESTION_GROUPS = ['General help', 'CRM modules'];
const TYPING_DELAY_MS = 450;

function ChatBubbleIcon() {
    return (
        <svg
            width="22"
            height="22"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z" />
        </svg>
    );
}

function SendIcon() {
    return (
        <svg
            width="16"
            height="16"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="m22 2-7 20-4-9-9-4Z" />
            <path d="M22 2 11 13" />
        </svg>
    );
}

const welcomeMessages = () => [{ from: 'bot', text: WELCOME_MESSAGE }];

export default function HelpChatbot({ initialAuthUser = null }) {
    const [authenticated, setAuthenticated] = useState(() => {
        if (initialAuthUser) {
            return true;
        }

        try {
            const pageData = document.getElementById('app')?.dataset.page;

            return pageData ? Boolean(JSON.parse(pageData)?.props?.authUser) : false;
        } catch {
            return false;
        }
    });
    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState(welcomeMessages);
    const [draft, setDraft] = useState('');
    const [typing, setTyping] = useState(false);
    const messagesRef = useRef(null);
    const inputRef = useRef(null);
    const timerRef = useRef(null);

    useEffect(() => {
        const removeListener = router.on('success', (event) => {
            setAuthenticated(Boolean(event.detail?.page?.props?.authUser));
        });

        return removeListener;
    }, []);

    useEffect(() => () => {
        if (timerRef.current) {
            clearTimeout(timerRef.current);
        }
    }, []);

    useEffect(() => {
        if (open) {
            inputRef.current?.focus();
        }
    }, [open]);

    useEffect(() => {
        const container = messagesRef.current;

        if (container) {
            container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' });
        }
    }, [messages, typing, open]);

    if (!authenticated) {
        return null;
    }

    function send(text) {
        const value = String(text ?? draft).trim();

        if (!value || typing) {
            return;
        }

        setMessages((current) => [...current, { from: 'user', text: value }]);
        setDraft('');
        setTyping(true);

        if (inputRef.current) {
            inputRef.current.style.height = 'auto';
        }

        timerRef.current = setTimeout(() => {
            const match = findAnswer(value);
            setMessages((current) => [
                ...current,
                { from: 'bot', text: match ? match.answer : FALLBACK_MESSAGE },
            ]);
            setTyping(false);
            inputRef.current?.focus();
        }, TYPING_DELAY_MS);
    }

    function clearChat() {
        if (messages.length > 1 && !window.confirm('Clear this conversation?')) {
            return;
        }

        if (timerRef.current) {
            clearTimeout(timerRef.current);
        }

        setMessages(welcomeMessages());
        setTyping(false);
        setDraft('');
        inputRef.current?.focus();
    }

    function onInputKeyDown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            send();
        }
    }

    function resizeInput(event) {
        const input = event.currentTarget;
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 96)}px`;
    }

    const showSuggestions = messages.length <= 1;

    return (
        <div className="help-chatbot-root">
            {open && (
                <section className="help-chatbot-panel" role="dialog" aria-label="SmartCRM Assistant">
                    <div className="help-chatbot-header">
                        <div className="help-chatbot-heading">
                            <span className="help-chatbot-avatar" aria-hidden="true">
                                <ChatBubbleIcon />
                            </span>
                            <span className="help-chatbot-title">
                                <strong>SmartCRM Assistant</strong>
                                <small>
                                    <span className="help-chatbot-online-dot" aria-hidden="true" />
                                    Online — basic help answers
                                </small>
                            </span>
                        </div>
                        <div className="help-chatbot-actions">
                            <button
                                type="button"
                                className="help-chatbot-clear"
                                onClick={clearChat}
                                aria-label="Clear chat"
                            >
                                Clear
                            </button>
                            <button
                                type="button"
                                className="help-chatbot-close"
                                onClick={() => setOpen(false)}
                                aria-label="Close chat"
                            >
                                <Icon name="close" size={16} />
                            </button>
                        </div>
                    </div>

                    <div className="help-chatbot-messages" ref={messagesRef}>
                        {messages.map((message, index) => (
                            <div
                                key={index}
                                className={`help-chatbot-row help-chatbot-row-${message.from}`}
                            >
                                <div className="help-chatbot-bubble">{message.text}</div>
                            </div>
                        ))}
                        {typing && (
                            <div className="help-chatbot-row help-chatbot-row-bot">
                                <div className="help-chatbot-bubble help-chatbot-typing" aria-label="Assistant is typing">
                                    <span />
                                    <span />
                                    <span />
                                </div>
                            </div>
                        )}
                    </div>

                    {showSuggestions && (
                        <div className="help-chatbot-suggestions">
                            {SUGGESTION_GROUPS.map((group) => (
                                <div key={group} className="help-chatbot-suggestion-group">
                                    <span className="help-chatbot-suggestion-label">{group}</span>
                                    <div className="help-chatbot-suggestion-chips">
                                        {FAQ_ENTRIES.filter((entry) => entry.category === group).map((entry) => (
                                            <button
                                                key={entry.id}
                                                type="button"
                                                className="help-chatbot-chip"
                                                onClick={() => send(entry.question)}
                                            >
                                                {entry.question}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    <form
                        className="help-chatbot-input-row"
                        onSubmit={(event) => {
                            event.preventDefault();
                            send();
                        }}
                    >
                        <textarea
                            ref={inputRef}
                            className="help-chatbot-input"
                            placeholder="Ask a question…"
                            aria-label="Ask a question"
                            rows="1"
                            value={draft}
                            onChange={(event) => {
                                setDraft(event.target.value);
                                resizeInput(event);
                            }}
                            onKeyDown={onInputKeyDown}
                        />
                        <button
                            type="submit"
                            className="help-chatbot-send"
                            aria-label="Send message"
                            disabled={!draft.trim() || typing}
                        >
                            <SendIcon />
                        </button>
                    </form>
                </section>
            )}

            <button
                type="button"
                className="help-chatbot-launcher"
                aria-label={open ? 'Close SmartCRM Assistant chat' : 'Open SmartCRM Assistant chat'}
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                {open ? <Icon name="close" size={20} /> : <ChatBubbleIcon />}
            </button>
        </div>
    );
}

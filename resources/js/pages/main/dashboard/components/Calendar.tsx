import Calendar from 'react-calendar';
import { useState } from 'react';
import type { Evento } from '@/types/model/event';

function formatDate(date: Date) {
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

const labels = { payable: 'Prevista', paid: 'Pagamento registrado', subscription: 'Compromisso' };

export default function MyCalendar({ events, initialDate = new Date() }: { events: Record<string, Evento[]>; initialDate?: Date }) {
    const [date, setDate] = useState(initialDate);
    const items = events[formatDate(date)] ?? [];

    return (
        <div>
            <Calendar
                locale="pt-BR"
                value={date}
                onChange={(value) => value instanceof Date && setDate(value)}
                minDetail="month"
                showNavigation
                next2Label={null}
                prev2Label={null}
                nextAriaLabel="Próximo mês"
                prevAriaLabel="Mês anterior"
                navigationAriaLabel="Mês e ano em exibição"
                tileClassName={({ date: day, view }) =>
                    view === 'month' && events[formatDate(day)]?.some((event) => event.type === 'payable')
                        ? 'ledger-calendar-due' : ''
                }
                tileContent={({ date: day, view }) => {
                    if (view !== 'month') return null;
                    const dayEvents = events[formatDate(day)] ?? [];
                    if (!dayEvents.length) return null;
                    const due = dayEvents.some((event) => event.type === 'payable');
                    return <span className="mt-1 block truncate text-[10px] font-medium sm:text-xs" title={dayEvents.map((event) => event.label).join(', ')}>{dayEvents.length} {due ? 'prevista(s)' : 'evento(s)'}</span>;
                }}
            />
            <div className="mt-5 border-t border-white/10 pt-4" aria-live="polite">
                <h3 className="text-sm font-semibold text-white">{date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' })}</h3>
                {items.length ? <ul className="mt-2 space-y-2">{items.map((event, index) => (
                    <li key={`${event.label}-${index}`} className="flex items-center justify-between gap-3 rounded-md bg-zinc-800 px-3 py-2 text-sm">
                        <span className="min-w-0 break-words">{event.label}</span>
                        <span className={`shrink-0 text-xs ${event.type === 'payable' ? 'text-rose-200' : 'text-zinc-300'}`}>{labels[event.type]}</span>
                    </li>
                ))}</ul> : <p className="mt-2 text-sm text-zinc-400">Nenhum evento nesta data.</p>}
            </div>
        </div>
    );
}

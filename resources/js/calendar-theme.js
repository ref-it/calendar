import { joinClassNames } from 'fullcalendar';
import { svgIcon } from './icons';

const line = 'border-zinc-800/10 dark:border-white/10';
const focus = 'focus-visible:outline-2 outline-accent';
const rowHover = 'hover:bg-zinc-800/5 dark:hover:bg-white/10';
const muted = 'text-zinc-500 dark:text-zinc-400';
const sticky = 'top-(--calendar-sticky-top)! bg-(--calendar-bg)';

const isCancelled = ({ event }) => event.extendedProps.cancelled;
const iconContent = (name) => () => ({ domNodes: [svgIcon(name, 'size-5')] });

const dayClass = ({ isOther, isToday }) => joinClassNames('border', line, isOther && 'bg-zinc-800/2 dark:bg-black/10', isToday && 'bg-accent/4');

const isWeek = ({ view }) => view.type === 'dayGridWeek';
const weekCard = 'event-tint mb-2 transition-[filter] hover:brightness-97 dark:hover:brightness-110';

const dayRow = {
    listItemEventClass: (info) => isWeek(info) ? joinClassNames(
        weekCard, 'mx-2 rounded-md px-2.5 py-2',
        isCancelled(info) && 'opacity-60',
    ) : joinClassNames(
        'mx-0.5 mb-px items-center gap-1 rounded-md px-1 py-0.5 text-xs transition-colors',
        'in-[.calendar-popover]:mx-0 in-[.calendar-popover]:mb-0.5 in-[.calendar-popover]:items-baseline in-[.calendar-popover]:gap-2 in-[.calendar-popover]:px-2 in-[.calendar-popover]:py-1 in-[.calendar-popover]:text-sm',
        rowHover,
        isCancelled(info) && 'opacity-55',
    ),
    listItemEventBeforeClass: (info) => (isWeek(info) ? 'hidden' : 'size-2 shrink-0 rounded-full bg-(--fc-event-color) in-[.calendar-popover]:-translate-y-px'),
    listItemEventInnerClass: (info) => (isWeek(info) ? 'min-w-0' : 'flex gap-1 overflow-clip in-[.calendar-popover]:contents'),
    listItemEventTimeClass: joinClassNames('shrink-0 tabular-nums in-[.calendar-popover]:-order-1 in-[.calendar-popover]:w-10', muted),
    listItemEventTitleClass: (info) => joinClassNames(
        'min-w-0 overflow-hidden font-medium whitespace-nowrap in-[.calendar-popover]:whitespace-normal in-[.calendar-popover]:hyphens-auto in-[.calendar-popover]:[overflow-wrap:anywhere]',
        isCancelled(info) && 'line-through',
    ),
    rowMoreLinkClass: joinClassNames('mx-0.5 mb-px self-start rounded-md px-1 py-0.5 text-xs font-medium', muted, rowHover),
};

export default {
    name: 'calendar-theme',
    optionDefaults: {
        className: 'gap-4 text-sm',
        viewClass: joinClassNames('overflow-clip rounded-xl border bg-(--calendar-bg) bg-clip-padding shadow-xs dark:bg-clip-border dark:shadow-none in-data-[mode=map]:hidden!', line),

        toolbarLayout: 'none',
        toolbarClass: 'flex flex-wrap items-center justify-between gap-3',
        toolbarSectionClass: ({ name }) => joinClassNames(
            'flex items-center gap-3',
            name === 'center' && 'max-sm:order-first max-sm:w-full',
            name === 'end' && 'max-sm:ms-auto',
        ),
        toolbarTitleClass: 'text-base font-semibold sm:text-lg',
        buttonGroupClass: ({ hasSelection }) => (hasSelection
            ? 'flex h-10 rounded-lg bg-zinc-800/5 p-1 dark:bg-white/10'
            : 'flex rounded-lg shadow-xs'),
        buttonClass: ({ name, buttonGroup, isIconOnly, isSelected, isDisabled }) => joinClassNames(
            'flex items-center justify-center text-sm font-medium whitespace-nowrap transition-colors',
            focus,
            isDisabled && 'pointer-events-none opacity-50',
            buttonGroup?.hasSelection
                ? joinClassNames('rounded-md px-3 sm:px-4', isSelected
                    ? 'bg-white text-zinc-800 shadow-xs dark:bg-white/20 dark:text-white'
                    : 'text-zinc-600 hover:text-zinc-800 dark:text-white/70 dark:hover:text-white')
                : joinClassNames(
                    'h-10 border border-zinc-200 border-b-zinc-300/80 bg-white text-zinc-800 hover:bg-zinc-50 focus-visible:z-10 dark:border-zinc-600 dark:bg-zinc-700 dark:text-white dark:hover:bg-zinc-600/75',
                    isIconOnly ? 'w-10' : 'px-4',
                    buttonGroup ? 'relative not-first:border-s-0 first:rounded-s-lg last:rounded-e-lg' : 'rounded-lg shadow-xs',
                ),
            name === 'listMonth' && 'in-data-[mode=map]:hidden',
        ),
        buttons: {
            prev: { iconContent: iconContent('chevronLeft') },
            next: { iconContent: iconContent('chevronRight') },
        },

        eventClass: joinClassNames('cursor-pointer', focus),
        blockEventClass: (info) => isWeek(info) ? joinClassNames(weekCard, isCancelled(info) && 'opacity-60') : isCancelled(info)
            ? 'bg-[color-mix(in_oklab,var(--fc-event-color)_8%,var(--calendar-bg))]'
            : 'bg-[color-mix(in_oklab,var(--fc-event-color)_18%,var(--calendar-bg))] transition-colors hover:bg-[color-mix(in_oklab,var(--fc-event-color)_28%,var(--calendar-bg))] dark:bg-[color-mix(in_oklab,var(--fc-event-color)_40%,var(--calendar-bg))] dark:hover:bg-[color-mix(in_oklab,var(--fc-event-color)_50%,var(--calendar-bg))]',
        blockEventInnerClass: (info) => isCancelled(info)
            ? muted
            : 'text-[color-mix(in_oklab,var(--fc-event-color)_60%,black)] dark:text-[color-mix(in_oklab,var(--fc-event-color)_35%,white)]',
        blockEventTitleClass: (info) => isCancelled(info) && 'line-through',
        rowEventClass: ({ isStart, isEnd, view }) => isWeek({ view }) ? joinClassNames(
            isStart && 'ms-2 rounded-s-md',
            isEnd && 'me-2 rounded-e-md',
        ) : joinClassNames(
            'mb-px in-[.calendar-popover]:mx-0 in-[.calendar-popover]:mb-0.5 in-[.calendar-popover]:rounded-md',
            isStart && 'ms-0.5 rounded-s-md',
            isEnd && 'me-0.5 rounded-e-md',
        ),
        rowEventInnerClass: (info) => isWeek(info) ? 'flex gap-1.5 px-2.5 py-2 text-sm leading-snug font-semibold' : 'flex gap-1 px-1.5 py-0.5 font-medium text-xs in-[.calendar-popover]:px-2 in-[.calendar-popover]:py-1 in-[.calendar-popover]:text-sm',
        rowEventTimeClass: 'shrink-0 tabular-nums',
        rowEventTitleClass: 'min-w-0 overflow-hidden whitespace-nowrap',
        columnEventClass: ({ isStart, isEnd }) => joinClassNames(
            'ring ring-(--calendar-bg)',
            isStart && 'rounded-t-md',
            isEnd && 'mb-px rounded-b-md',
        ),
        columnEventInnerClass: ({ isShort }) => joinClassNames(
            'flex overflow-clip px-1 text-xs',
            isShort ? 'items-center gap-1' : 'flex-col py-0.5',
        ),
        columnEventTimeClass: 'shrink-0 overflow-hidden text-[0.6875rem] whitespace-nowrap tabular-nums',
        columnEventTitleClass: ({ isShort }) => joinClassNames(
            'min-w-0 overflow-hidden font-medium',
            isShort ? 'whitespace-nowrap' : 'hyphens-auto [overflow-wrap:anywhere]',
        ),

        moreLinkClass: focus,
        moreLinkInnerClass: 'overflow-hidden whitespace-nowrap',
        columnMoreLinkClass: 'mb-px rounded-md bg-zinc-200 p-0.5 text-xs ring ring-(--calendar-bg) dark:bg-zinc-700',

        navLinkClass: joinClassNames('transition-colors focus-visible:-outline-offset-2', focus),
        tableHeaderClass: sticky,
        dayHeaderRowClass: joinClassNames('border', line),
        dayHeaderAlign: ({ inPopover }) => (inPopover ? 'start' : 'center'),
        dayHeaderClass: ({ inPopover }) => joinClassNames(inPopover ? 'border-b' : 'border', line),
        dayHeaderInnerClass: ({ inPopover, isToday }) => (inPopover
            ? 'py-3 ps-4 pe-10 font-semibold text-zinc-800 dark:text-white'
            : joinClassNames('px-1 py-2 font-medium', isToday ? 'text-accent-content' : muted)),
        dayHeaderDividerClass: joinClassNames('border-b', line),
        dayRowClass: joinClassNames('border', line),
        dayCellClass: (info) => (info.inPopover ? '' : dayClass(info)),
        dayCellTopClass: 'flex justify-end',
        dayCellTopInnerClass: ({ isOther, isToday, hasNavLink }) => joinClassNames(
            'm-1 flex h-6 min-w-6 items-center justify-center rounded-md px-1 tabular-nums',
            isToday && 'bg-accent font-medium text-accent-foreground',
            !isToday && (isOther ? 'text-zinc-400 dark:text-zinc-500' : 'text-zinc-800 dark:text-white'),
            !isToday && hasNavLink && rowHover,
        ),
        dayCellInnerClass: ({ inPopover }) => inPopover && 'p-2',
        inlineWeekNumberClass: joinClassNames('absolute start-1 top-1 flex h-6 items-center rounded-md px-1 text-xs', muted, rowHover),
        weekNumberHeaderClass: 'items-center justify-end',
        weekNumberHeaderInnerClass: joinClassNames('px-1.5 text-xs', muted),
        fillerClass: joinClassNames('border opacity-50', line),

        popoverClass: 'calendar-popover z-20 max-h-[80vh] max-w-80 min-w-64 overflow-y-auto rounded-xl border border-zinc-200 bg-white text-sm shadow-lg [--calendar-bg:white] dark:border-zinc-600 dark:bg-zinc-700 dark:[--calendar-bg:var(--color-zinc-700)]',
        popoverCloseClass: joinClassNames(
            'absolute end-2 top-2 size-7 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-white/10 dark:hover:text-white',
            focus,
        ),
        popoverCloseContent: () => ({ domNodes: [svgIcon('x', 'size-4')] }),

        dayLaneClass: dayClass,
        dayLaneInnerClass: ({ isStack }) => (isStack ? 'm-1' : 'ms-0.5 me-[2.5%]'),
        slotLaneClass: ({ isMinor }) => joinClassNames('border', line, isMinor && 'border-dotted'),
        slotHeaderClass: joinClassNames('justify-end border', line),
        slotHeaderInnerClass: joinClassNames('px-1.5 py-0.5 text-xs whitespace-nowrap', muted),
        slotHeaderDividerClass: joinClassNames('border-e', line),
        allDayHeaderClass: 'items-center justify-end',
        allDayHeaderInnerClass: joinClassNames('px-1.5 py-2 text-xs', muted),
        allDayDividerClass: joinClassNames('border-b', line),
        nowIndicatorHeaderClass: 'start-0 -mt-[5px] border-y-[5px] border-s-[6px] border-y-transparent border-s-red-500',
        nowIndicatorLineClass: 'border-t-2 border-red-500',

        listDayClass: ({ isLast }) => !isLast && joinClassNames('border-b', line),
        listDayHeaderClass: joinClassNames(
            'z-2 flex flex-wrap justify-between gap-x-3 border-b bg-[color-mix(in_oklab,var(--color-zinc-800)_3%,var(--calendar-bg))] px-2 py-2 sm:px-3.5 dark:bg-[color-mix(in_oklab,white_5%,var(--calendar-bg))]',
            'top-(--calendar-sticky-top)!',
            line,
        ),
        listDayHeaderInnerClass: ({ level }) => (level ? muted : 'font-medium text-zinc-800 dark:text-white'),
        noEventsClass: 'flex items-center justify-center',
        noEventsInnerClass: joinClassNames('px-3 py-16 text-center', muted),
    },
    views: {
        dayGrid: { ...dayRow, dayCellBottomClass: 'min-h-px' },
        dayGridWeek: {
            dayHeaderAlign: 'start',
            dayCellClass: 'min-h-80!',
            dayCellTopClass: 'min-h-2',
            rowEventTitleClass: 'whitespace-normal! hyphens-auto [overflow-wrap:anywhere]',
        },
        timeGrid: { ...dayRow, dayCellBottomClass: 'min-h-3' },
        list: {
            viewClass: 'in-[.calendar-embed]:rounded-none in-[.calendar-embed]:border-x-0 in-[.calendar-embed]:shadow-none',
            listItemEventClass: ({ isFirst }) => joinClassNames(
                'gap-3 px-2 py-2 transition-colors sm:px-3.5 has-[button:focus-visible]:outline-2 has-[button:focus-visible]:-outline-offset-2',
                rowHover,
                !isFirst && 'border-t',
                line,
            ),
            listItemEventBeforeClass: 'mt-1.25 size-2.5 shrink-0 rounded-full bg-(--fc-event-color)',
            listItemEventInnerClass: 'contents',
            listItemEventTimeClass: joinClassNames('-order-1 shrink-0 tabular-nums', muted),
        },
    },
};

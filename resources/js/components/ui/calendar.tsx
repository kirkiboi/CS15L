import { DayPicker, getDefaultClassNames, type Matcher } from 'react-day-picker';
import 'react-day-picker/style.css';
import { cn } from '@/lib/utils';

type CalendarProps = {
    selected?: Date;
    onSelect?: (date: Date | undefined) => void;
    disabled?: Matcher | Matcher[];
    defaultMonth?: Date;
    className?: string;
};

export function Calendar({
    selected,
    onSelect,
    disabled,
    defaultMonth,
    className,
}: CalendarProps) {
    const defaultClassNames = getDefaultClassNames();

    return (
        <DayPicker
            mode="single"
            selected={selected}
            onSelect={onSelect}
            disabled={disabled}
            defaultMonth={defaultMonth}
            className={cn('p-3', className)}
            classNames={{
                ...defaultClassNames,
                months: 'flex flex-col sm:flex-row gap-4',
                month: 'space-y-4',
                month_caption: 'flex justify-center pt-1 relative items-center',
                caption_label: 'text-sm font-medium',
                nav: 'flex items-center gap-1',
                button_previous: 'absolute left-1 size-7 bg-transparent p-0 opacity-50 hover:opacity-100',
                button_next: 'absolute right-1 size-7 bg-transparent p-0 opacity-50 hover:opacity-100',
                month_grid: 'w-full border-collapse space-y-1',
                weekdays: 'flex',
                weekday: 'text-muted-foreground rounded-md w-9 font-normal text-[0.8rem]',
                week: 'flex w-full mt-2',
                day: 'h-9 w-9 text-center text-sm p-0 relative',
                day_button: 'size-9 p-0 font-normal rounded-md hover:bg-accent hover:text-accent-foreground',
                selected: 'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground',
                today: 'bg-accent text-accent-foreground',
                disabled: 'text-muted-foreground opacity-40 cursor-not-allowed',
                outside: 'text-muted-foreground opacity-40',
                hidden: 'invisible',
            }}
        />
    );
}

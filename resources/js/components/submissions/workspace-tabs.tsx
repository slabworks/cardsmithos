import { useId } from 'react';
import type { ReactNode } from 'react';
import {
    SectionTabLabel,
    sectionTabClassName,
    sectionTabListClassName,
} from '@/components/section-tabs';

type Props = {
    label: string;
    value: string;
    onValueChange: (value: string) => void;
    tabs: {
        value: string;
        label: string;
        shortLabel?: string;
        content: ReactNode;
    }[];
};

export default function WorkspaceTabs({
    label,
    value,
    onValueChange,
    tabs,
}: Props) {
    const id = useId();

    return (
        <div className="min-w-0 space-y-6">
            <div
                role="tablist"
                aria-label={label}
                className={sectionTabListClassName}
            >
                {tabs.map((tab, index) => (
                    <button
                        key={tab.value}
                        type="button"
                        role="tab"
                        id={`${id}-tab-${tab.value}`}
                        aria-controls={`${id}-panel-${tab.value}`}
                        aria-selected={value === tab.value}
                        tabIndex={value === tab.value ? 0 : -1}
                        className={sectionTabClassName(value === tab.value)}
                        onClick={() => onValueChange(tab.value)}
                        onKeyDown={(event) => {
                            let next = index;
                            if (event.key === 'ArrowRight')
                                next = (index + 1) % tabs.length;
                            else if (event.key === 'ArrowLeft')
                                next = (index - 1 + tabs.length) % tabs.length;
                            else if (event.key === 'Home') next = 0;
                            else if (event.key === 'End')
                                next = tabs.length - 1;
                            else return;
                            event.preventDefault();
                            onValueChange(tabs[next].value);
                            document
                                .getElementById(`${id}-tab-${tabs[next].value}`)
                                ?.focus();
                        }}
                    >
                        <SectionTabLabel
                            label={tab.label}
                            shortLabel={tab.shortLabel}
                        />
                    </button>
                ))}
            </div>
            {tabs.map((tab) => (
                <div
                    key={tab.value}
                    role="tabpanel"
                    id={`${id}-panel-${tab.value}`}
                    aria-labelledby={`${id}-tab-${tab.value}`}
                    hidden={value !== tab.value}
                    tabIndex={0}
                >
                    {tab.content}
                </div>
            ))}
        </div>
    );
}

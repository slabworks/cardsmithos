import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name, workspaceBrand } = usePage().props;

    return (
        <>
            <AppLogoIcon
                src={workspaceBrand?.logoUrl ?? '/logo.png'}
                className="size-8 object-contain"
                alt=""
            />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {workspaceBrand?.name ?? name}
                </span>
            </div>
        </>
    );
}

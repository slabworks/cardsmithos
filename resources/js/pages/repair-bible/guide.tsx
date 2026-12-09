import { Head } from '@inertiajs/react';

export default function Guide({ html }: { html: string }) {
    return (
        <main className="mx-auto max-w-3xl p-6">
            <Head title="Community technique guide" />
            <article
                className="space-y-4 [&_a]:underline [&_h1]:text-2xl [&_h2]:text-xl [&_h3]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc"
                dangerouslySetInnerHTML={{ __html: html }}
            />
        </main>
    );
}

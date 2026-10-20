import { Head, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';

export default function DocumentMeta({ children }: PropsWithChildren) {
    const { seo } = usePage().props;

    return (
        <>
            <Head>
                <meta
                    head-key="description"
                    name="description"
                    content={seo.description}
                />
                <meta head-key="robots" name="robots" content={seo.robots} />
                <link
                    head-key="canonical"
                    rel="canonical"
                    href={seo.canonical}
                />
                <meta
                    head-key="og:type"
                    property="og:type"
                    content={seo.ogType}
                />
                <meta
                    head-key="og:site_name"
                    property="og:site_name"
                    content={seo.siteName}
                />
                <meta
                    head-key="og:url"
                    property="og:url"
                    content={seo.canonical}
                />
                <meta
                    head-key="og:title"
                    property="og:title"
                    content={seo.title}
                />
                <meta
                    head-key="og:description"
                    property="og:description"
                    content={seo.description}
                />
                <meta
                    head-key="og:image"
                    property="og:image"
                    content={seo.image}
                />
                <meta
                    head-key="og:image:type"
                    property="og:image:type"
                    content={seo.imageType}
                />
                <meta
                    head-key="og:image:width"
                    property="og:image:width"
                    content={String(seo.imageWidth)}
                />
                <meta
                    head-key="og:image:height"
                    property="og:image:height"
                    content={String(seo.imageHeight)}
                />
                <meta
                    head-key="og:image:alt"
                    property="og:image:alt"
                    content={seo.imageAlt}
                />
                <meta
                    head-key="twitter:card"
                    name="twitter:card"
                    content="summary_large_image"
                />
                <meta
                    head-key="twitter:title"
                    name="twitter:title"
                    content={seo.title}
                />
                <meta
                    head-key="twitter:description"
                    name="twitter:description"
                    content={seo.description}
                />
                <meta
                    head-key="twitter:image"
                    name="twitter:image"
                    content={seo.image}
                />
                {seo.keywords ? (
                    <meta
                        head-key="keywords"
                        name="keywords"
                        content={seo.keywords}
                    />
                ) : null}
                {seo.jsonLd ? (
                    <script head-key="json-ld" type="application/ld+json">
                        {seo.jsonLd}
                    </script>
                ) : null}
            </Head>
            {children}
        </>
    );
}

import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import CardPhotoMarkOverlay, {
    MarkLabel,
    MarkShape,
} from './card-photo-mark-overlay';

test('circle marks scale from the normalized bounds to the displayed image', () => {
    const html = renderToStaticMarkup(
        <svg>
            <MarkShape
                type="circle"
                geometry={{ x: 0.25, y: 0.25, width: 0.5, height: 0.25 }}
                size={{ w: 400, h: 240 }}
                completed={false}
                selected={false}
            />
        </svg>,
    );

    expect(html).toContain('<ellipse cx="200" cy="90" rx="100" ry="30"');
});

test('arrow marks scale both ends and draw an arrowhead', () => {
    const html = renderToStaticMarkup(
        <svg>
            <MarkShape
                type="arrow"
                geometry={{ x1: 0.25, y1: 0.5, x2: 0.75, y2: 0.25 }}
                size={{ w: 400, h: 240 }}
                completed={false}
                selected={false}
            />
        </svg>,
    );

    expect(html).toContain('<line x1="100" y1="120" x2="300" y2="60"');
    expect(html).toContain('<polygon points="300,60 ');
});

test('completed labels appear struck through at the marked position', () => {
    const html = renderToStaticMarkup(
        <MarkLabel
            type="text"
            geometry={{ x: 0.25, y: 0.75 }}
            label="Edge whitening"
            completed
            selected={false}
        />,
    );

    expect(html).toContain('line-through');
    expect(html).toContain('left:25%;top:75%');
    expect(html).toContain('Edge whitening');
});

test('unmarked photos have no overlay', () => {
    expect(renderToStaticMarkup(<CardPhotoMarkOverlay marks={[]} />)).toBe('');
});

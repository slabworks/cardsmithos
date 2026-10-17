import type { Card } from '@/types';

export function photoCount(card: Card): number {
    return card.photos.length + card.customerUpdate.photos.length;
}

export function openIssueCount(card: Card): number {
    return [...card.photos, ...card.customerUpdate.photos].reduce(
        (total, photo) =>
            total +
            (photo.marks?.filter((mark) => !mark.completed).length ?? 0),
        0,
    );
}

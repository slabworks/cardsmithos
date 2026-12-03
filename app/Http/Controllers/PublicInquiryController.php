<?php

namespace App\Http\Controllers;

use App\Actions\Inquiries\CanadaPostBoxPrices;
use App\Catalog\CatalogGames;
use App\Catalog\SearchCatalogCards;
use App\Enums\CardIssue;
use App\Enums\Tcg;
use App\Http\Requests\StoreInquiryRequest;
use App\Models\BusinessSettings;
use App\Models\CatalogCard;
use App\Models\Inquiry;
use App\Notifications\Inquiries\InquirySubmitted;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PublicInquiryController extends Controller
{
    public function create(Request $request, string $slug, CanadaPostBoxPrices $shippingPrices): Response
    {
        $shop = $this->shop($slug);

        $contact = $request->session()->get('inquiry_contact.'.$shop->id);

        return Inertia::render('inquiry/create', [
            'shop' => ['logoUrl' => $shop->logoUrl(), 'name' => $shop->company_name ?? $shop->team->name, 'slug' => $shop->store_slug],
            'contact' => is_array($contact) ? Arr::only($contact, ['name', 'email']) : null,
            'tcgs' => Tcg::options(),
            'cardIssues' => CardIssue::options(),
            'catalogGames' => CatalogGames::enabled(),
            'shippingPrices' => $shippingPrices->current(),
        ]);
    }

    public function searchCards(Request $request, string $slug, SearchCatalogCards $search): JsonResponse
    {
        $this->shop($slug);
        $request->validate([
            'q' => ['required', 'string', 'max:255'],
            'tcg' => ['required', 'string', 'max:50'],
        ]);

        return response()->json(['cards' => $search->handle($request->string('tcg')->toString(), $request->string('q')->toString())]);
    }

    public function store(StoreInquiryRequest $request, string $slug): RedirectResponse
    {
        $shop = $this->shop($slug);
        $contact = [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
        ];
        $validatedCards = $request->validated('cards');
        $rows = is_array($validatedCards) ? array_filter($validatedCards, is_array(...)) : [];
        $catalog = CatalogCard::query()->with('catalogSet')
            ->whereIn('id', array_filter(array_column($rows, 'catalog_card_id')))->get()->keyBy('id');
        $cards = array_map(function (array $row) use ($catalog): array {
            $card = [
                'name' => $row['card_name'],
                ...Arr::except($row, ['card_name', 'photos', 'photo_annotations']),
            ];
            $catalogId = $card['catalog_card_id'] ?? null;
            $printing = is_numeric($catalogId) ? $catalog->get((int) $catalogId) : null;
            if ($printing) {
                $card = array_merge($card, [
                    'name' => $printing->name,
                    'tcg' => $printing->game->value,
                    'collector_number' => $printing->collectorNumber(),
                    'set_name' => $printing->catalogSet->name,
                ]);
            }

            return $card;
        }, $rows);

        $inquiry = DB::transaction(function () use ($shop, $contact, $cards, $request): Inquiry {
            $inquiry = $shop->team->inquiries()->create([
                ...$contact,
                'in_person_drop_off' => $request->boolean('in_person_drop_off'),
                'cards' => $cards,
            ]);
            try {
                foreach ($cards as $index => $card) {
                    foreach ($request->file("cards.{$index}.photos", []) as $photoIndex => $photo) {
                        $annotations = $request->photoAnnotations($index, $photoIndex);
                        $inquiry->addMedia($photo)
                            ->withCustomProperties(['card_index' => $index, 'annotations' => $annotations])
                            ->toMediaCollection(Inquiry::PHOTOS_COLLECTION);
                    }
                }
            } catch (Throwable $exception) {
                $inquiry->clearMediaCollection(Inquiry::PHOTOS_COLLECTION);
                throw $exception;
            }

            return $inquiry;
        });

        $shop->team->owner()?->notify(new InquirySubmitted($inquiry));

        $request->session()->put('inquiry_contact.'.$shop->id, $contact);
        $request->session()->put('inquiry_receipt.'.$shop->id, $inquiry->id);

        return to_route('inquiry.received', $slug);
    }

    public function received(Request $request, string $slug): Response
    {
        $shop = $this->shop($slug);
        abort_unless($request->session()->has('inquiry_receipt.'.$shop->id), 404);

        return Inertia::render('inquiry/received', [
            'shop' => ['logoUrl' => $shop->logoUrl(), 'name' => $shop->company_name ?? $shop->team->name, 'slug' => $shop->store_slug],
        ]);
    }

    private function shop(string $slug): BusinessSettings
    {
        return BusinessSettings::query()->listed()->where('store_slug', $slug)
            ->with('team')->firstOrFail();
    }
}

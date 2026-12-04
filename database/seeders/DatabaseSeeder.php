<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\CustomerCardStatus;
use App\Enums\CustomerPlatform;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\ReferralSource;
use App\Enums\ShipmentCarrier;
use App\Enums\SubmissionStatus;
use App\Enums\Tcg;
use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\CatalogCard;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $owner = $this->demoOwner();
        $team = $this->requireCurrentTeam($owner);
        $settings = $this->configureShop($team);

        $this->staff($team);
        $this->directoryShops($owner);
        $this->shopWork($team, $owner, $settings);
        $this->expenses($team, $owner);
        $this->call(RepairBibleSeeder::class);
    }

    private function demoOwner(): User
    {
        $owner = User::factory()->create([
            'name' => 'Alex Chen',
            'email' => 'test@example.com',
        ]);

        $this->requireCurrentTeam($owner)->update([
            'name' => 'Press & Restore',
        ]);

        return $owner->fresh(['currentTeam']) ?? $owner;
    }

    private function requireCurrentTeam(User $owner): Team
    {
        return $owner->currentTeam
            ?? throw new RuntimeException('The demo owner has no current team.');
    }

    private function configureShop(Team $team): BusinessSettings
    {
        return BusinessSettings::factory()
            ->for($team)
            ->hourly(75)
            ->flat(35)
            ->withTax(13)
            ->listed()
            ->create([
                'company_name' => 'Press & Restore',
                'store_slug' => 'press-and-restore',
                'bio' => 'Card restoration and pre-grade prep in Toronto. Creases, surface, and corners.',
                'currency' => Currency::Cad,
                'contact_email' => 'hello@pressandrestore.test',
                'contact_phone' => '416-555-0142',
                'instagram_handle' => 'pressandrestore',
                'tiktok_handle' => 'pressandrestore',
                'country' => 'CA',
                'location_name' => 'Toronto',
            ]);
    }

    private function staff(Team $team): void
    {
        $admin = User::factory()->create([
            'name' => 'Sam Rivera',
            'email' => 'admin@example.com',
        ]);
        $member = User::factory()->create([
            'name' => 'Riley Patel',
            'email' => 'member@example.com',
        ]);

        $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);

        $admin->switchTeam($team);
        $member->switchTeam($team);

        TeamInvitation::factory()->for($team)->create([
            'email' => 'jamie@example.com',
            'role' => TeamRole::Member,
            'invited_by' => $team->owner()?->id,
        ]);
    }

    private function directoryShops(User $demoOwner): void
    {
        $shops = [
            [
                'owner_name' => 'Jordan Hale',
                'owner_email' => 'jordan@cornercrease.test',
                'company_name' => 'Corner Crease Studio',
                'store_slug' => 'corner-crease',
                'bio' => 'Handheld pressing and surface work for Pokémon and One Piece.',
                'location_name' => 'Hamilton',
                'country' => 'CA',
                'currency' => Currency::Cad,
                'invite_demo_owner' => true,
            ],
            [
                'owner_name' => 'Casey Nguyen',
                'owner_email' => 'casey@slabandpress.test',
                'company_name' => 'Slab & Press',
                'store_slug' => 'slab-and-press',
                'bio' => 'Pre-grade prep and sports card restoration.',
                'location_name' => 'Austin',
                'country' => 'US',
                'currency' => Currency::Usd,
                'invite_demo_owner' => false,
            ],
            [
                'owner_name' => 'Morgan Ellis',
                'owner_email' => 'morgan@foilandfibre.test',
                'company_name' => 'Foil & Fibre',
                'store_slug' => 'foil-and-fibre',
                'bio' => 'Lorcana and Magic restoration by appointment.',
                'location_name' => 'Berlin',
                'country' => 'DE',
                'currency' => Currency::Eur,
                'invite_demo_owner' => false,
            ],
        ];

        foreach ($shops as $shop) {
            $owner = User::factory()->create([
                'name' => $shop['owner_name'],
                'email' => $shop['owner_email'],
            ]);

            $team = $this->requireCurrentTeam($owner);
            $team->update(['name' => $shop['company_name']]);

            BusinessSettings::factory()
                ->for($team)
                ->hourly(60)
                ->flat(25)
                ->listed()
                ->create([
                    'company_name' => $shop['company_name'],
                    'store_slug' => $shop['store_slug'],
                    'bio' => $shop['bio'],
                    'currency' => $shop['currency'],
                    'contact_email' => $shop['owner_email'],
                    'country' => $shop['country'],
                    'location_name' => $shop['location_name'],
                ]);

            if ($shop['invite_demo_owner']) {
                TeamInvitation::factory()->for($team)->create([
                    'email' => $demoOwner->email,
                    'role' => TeamRole::Member,
                    'invited_by' => $owner->id,
                ]);
            }
        }
    }

    private function shopWork(Team $team, User $user, BusinessSettings $settings): void
    {
        $customers = $this->customers($team, $user);
        $this->waivers($team, $customers);

        $this->pendingIntake($team, $user, $customers['ash'], $settings);
        $this->pendingIntakeMisty($team, $user, $customers['misty'], $settings);
        $this->inProgressMixedCards($team, $user, $customers['brock'], $settings);
        $this->inProgressWithInbound($team, $user, $customers['serena'], $settings);
        $this->completedThisMonth($team, $user, $customers['cynthia'], $settings);
        $this->completedLastMonth($team, $user, $customers['gary'], $settings);
        $this->completedWithManualFee($team, $user, $customers['dawn'], $settings);
        $this->cancelled($team, $user, $customers['oak'], $settings);
        $this->repeatCustomerJob($team, $user, $customers['ash'], $settings);
        $this->paymentHistory($team, $user, $customers, $settings);
        $this->oneOffPayments($team);
    }

    /**
     * @return array<string, Customer>
     */
    private function customers(Team $team, User $user): array
    {
        $profiles = [
            'ash' => [
                'name' => 'Ash Ketchum',
                'email' => 'ash@pallet.test',
                'phone' => '416-555-0101',
                'platform' => CustomerPlatform::Instagram,
                'handle' => '@ashcaught',
                'referral_source' => ReferralSource::Instagram,
                'notes' => 'Sends Pokémon vintage in batches. Prefers e-transfer.',
                'address' => true,
            ],
            'misty' => [
                'name' => 'Misty Waterflower',
                'email' => 'misty@cerulean.test',
                'phone' => '416-555-0102',
                'platform' => CustomerPlatform::TikTok,
                'handle' => '@waterqueen',
                'referral_source' => ReferralSource::TikTok,
                'notes' => null,
                'address' => true,
            ],
            'brock' => [
                'name' => 'Brock Harrison',
                'email' => 'brock@pewter.test',
                'phone' => '416-555-0103',
                'platform' => CustomerPlatform::Discord,
                'handle' => 'rocksolid#4400',
                'referral_source' => ReferralSource::Discord,
                'notes' => 'Local drop-off. No shipping.',
                'address' => false,
            ],
            'serena' => [
                'name' => 'Serena Yvonne',
                'email' => 'serena@kalos.test',
                'phone' => '647-555-0104',
                'platform' => CustomerPlatform::Email,
                'handle' => null,
                'referral_source' => ReferralSource::Website,
                'notes' => 'Wants photos before and after.',
                'address' => true,
            ],
            'gary' => [
                'name' => 'Gary Oak',
                'email' => 'gary@pallet.test',
                'phone' => '416-555-0105',
                'platform' => CustomerPlatform::Referral,
                'handle' => '@garyoak',
                'referral_source' => ReferralSource::Referral,
                'notes' => 'Referred by Ash.',
                'address' => false,
            ],
            'cynthia' => [
                'name' => 'Cynthia Shirona',
                'email' => 'cynthia@sinnoh.test',
                'phone' => '437-555-0106',
                'platform' => CustomerPlatform::Website,
                'handle' => null,
                'referral_source' => ReferralSource::Directory,
                'notes' => 'High-value singles only.',
                'address' => true,
            ],
            'oak' => [
                'name' => 'Professor Samuel Oak',
                'email' => 'oak@lab.test',
                'phone' => '416-555-0107',
                'platform' => CustomerPlatform::InPerson,
                'handle' => null,
                'referral_source' => ReferralSource::InPerson,
                'notes' => 'Met at the Toronto card show.',
                'address' => false,
            ],
            'dawn' => [
                'name' => 'Dawn Berlitz',
                'email' => 'dawn@twinleaf.test',
                'phone' => '905-555-0108',
                'platform' => CustomerPlatform::Facebook,
                'handle' => 'Dawn Berlitz',
                'referral_source' => ReferralSource::Facebook,
                'notes' => null,
                'address' => true,
            ],
        ];

        return Collection::make($profiles)
            ->mapWithKeys(function (array $profile, string $key) use ($team, $user) {
                $factory = Customer::factory()->for($team);

                if ($profile['address']) {
                    $factory = $factory->withAddress();
                }

                return [$key => $factory->create([
                    'user_id' => $user->id,
                    'name' => $profile['name'],
                    'email' => $profile['email'],
                    'phone' => $profile['phone'],
                    'platform' => $profile['platform'],
                    'handle' => $profile['handle'],
                    'referral_source' => $profile['referral_source'],
                    'notes' => $profile['notes'],
                ])];
            })
            ->all();
    }

    /**
     * @param  array<string, Customer>  $customers
     */
    private function waivers(Team $team, array $customers): void
    {
        ServiceWaiver::factory()->create(['team_id' => $team->id]);
        ServiceWaiver::factory()->signed()->create([
            'team_id' => $team->id,
            'signer_name' => 'Nora Blake',
            'signer_email' => 'nora@example.com',
            'card_roster' => $this->roster([
                ['name' => 'Charizard', 'tcg' => Tcg::Pokemon, 'collector_number' => '4', 'set_name' => 'Base', 'notes' => 'Crease along the top edge.'],
                ['name' => 'Pikachu', 'tcg' => Tcg::Pokemon, 'collector_number' => '58', 'set_name' => 'Base', 'notes' => null],
            ]),
        ]);
        ServiceWaiver::factory()->expired()->create(['team_id' => $team->id]);

        $rosters = [
            'ash' => [
                ['name' => 'Charizard', 'tcg' => Tcg::Pokemon, 'collector_number' => '4', 'set_name' => 'Base', 'notes' => 'Holo scratch near the name.'],
                ['name' => 'Blastoise', 'tcg' => Tcg::Pokemon, 'collector_number' => '2', 'set_name' => 'Base', 'notes' => null],
                ['name' => 'Venusaur', 'tcg' => Tcg::Pokemon, 'collector_number' => '15', 'set_name' => 'Base', 'notes' => 'Whitening on the back edge.'],
            ],
            'misty' => [
                ['name' => 'Starmie', 'tcg' => Tcg::Pokemon, 'collector_number' => '64', 'set_name' => 'Base', 'notes' => 'Corner bend.'],
            ],
            'brock' => [
                ['name' => 'Onix', 'tcg' => Tcg::Pokemon, 'collector_number' => '56', 'set_name' => 'Base', 'notes' => null],
                ['name' => 'Geodude', 'tcg' => Tcg::Pokemon, 'collector_number' => '47', 'set_name' => 'Base', 'notes' => 'Surface wear.'],
            ],
        ];

        foreach (['ash', 'misty', 'brock', 'serena', 'cynthia', 'gary', 'dawn'] as $key) {
            $customer = $customers[$key];

            ServiceWaiver::factory()->forCustomer($customer)->signed()->create([
                'signer_name' => $customer->name,
                'signer_email' => $customer->email,
                'card_roster' => isset($rosters[$key]) ? $this->roster($rosters[$key]) : null,
            ]);
        }
    }

    /**
     * @param  list<array{name: string, tcg: Tcg, collector_number: ?string, set_name: ?string, notes: ?string}>  $cards
     * @return list<array{catalog_card_id: ?int, name: string, tcg: string, collector_number: ?string, set_name: ?string, notes: ?string}>
     */
    private function roster(array $cards): array
    {
        return array_map(function (array $card): array {
            $matches = CatalogCard::query()
                ->with('catalogSet')
                ->where('game', $card['tcg'])
                ->where('name', $card['name']);
            $catalog = (clone $matches)->whereNotNull('image_path')->first() ?? $matches->first();

            return [
                'catalog_card_id' => $catalog?->id,
                'name' => $card['name'],
                'tcg' => $card['tcg']->value,
                'collector_number' => $catalog?->collectorNumber() ?? $card['collector_number'],
                'set_name' => $catalog?->catalogSet->name ?? $card['set_name'],
                'notes' => $card['notes'],
            ];
        }, $cards);
    }

    private function pendingIntake(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Pending,
                'notes' => 'Cards arrived yesterday. Ready to start.',
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->create(['name' => 'Charizard ex 223', 'tcg' => Tcg::Pokemon]),
            Card::factory()->for($submission)->create(['name' => 'Pikachu VMAX', 'tcg' => Tcg::Pokemon]),
        ]);
    }

    private function pendingIntakeMisty(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Pending,
                'notes' => 'Local drop-off this morning.',
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->create(['name' => 'Stitch Rock Star', 'tcg' => Tcg::Lorcana]),
        ]);
    }

    private function inProgressMixedCards(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::InProgress,
                'notes' => 'Local drop-off. Working through the binder.',
                'created_at' => now()->subDays(6),
                'updated_at' => now()->subHours(3),
            ]);

        $cards = [
            Card::factory()->for($submission)->inProgress()->create(['name' => 'Blue-Eyes White Dragon', 'tcg' => Tcg::YuGiOh]),
            Card::factory()->for($submission)->create(['name' => 'Dark Magician', 'tcg' => Tcg::YuGiOh]),
            Card::factory()->for($submission)->repaired()->create(['name' => 'Ash Blossom & Joyous Spring', 'tcg' => Tcg::YuGiOh]),
        ];

        $this->addCards($submission, $settings, $cards);

        $this->publishCustomerUpdate($cards[0], CustomerCardStatus::InProgress, "Surface cleaned.\nPressing the center crease.", null);
        $this->publishCustomerUpdate($cards[1], CustomerCardStatus::Pending, null, null);
        $this->publishCustomerUpdate($cards[2], CustomerCardStatus::Completed, "Whitened edges.\nLight press and sleeve.", null);

        $this->collectPayment($submission, PaymentMethod::Cash, now()->subDays(6)->toDateString(), null, '50.00');
    }

    private function inProgressWithInbound(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::InProgress,
                'notes' => 'Package arrived Tuesday. One card is high risk.',
                'created_at' => now()->subDays(9),
                'updated_at' => now()->subDay(),
            ]);

        $cards = [
            Card::factory()->for($submission)->inProgress()->hourly(5400)->create(['name' => 'Elsa Spirit of Winter', 'tcg' => Tcg::Lorcana]),
            Card::factory()->for($submission)->failed()->create(['name' => 'Mickey Mouse Brave Little Tailor', 'tcg' => Tcg::Lorcana]),
        ];

        $this->addCards($submission, $settings, $cards);

        $this->publishCustomerUpdate($cards[0], CustomerCardStatus::InProgress, "Received and photographed.\nStarted a gentle press.", null);
        $this->publishCustomerUpdate(
            $cards[1],
            CustomerCardStatus::NeedsDiscussion,
            'Stopped after the back started to lift.',
            'The back is beginning to delaminate. Do you want us to stop here or try a conservative hold?',
        );

        Shipment::factory()->for($submission)->inbound()->create([
            ...$customer->addressAttributes(),
            'amount' => '14.25',
            'shipped_at' => now()->subDays(8)->toDateString(),
            'carrier' => ShipmentCarrier::CanadaPost,
            'tracking_number' => 'CP123456789CA',
        ]);

        $this->collectPayment($submission, PaymentMethod::ETransfer, now()->subDays(8)->toDateString(), 'ET-DEP', '60.00');
    }

    private function completedThisMonth(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Complete,
                'notes' => 'Returned last week. Paid in full.',
                'created_at' => now()->subDays(18),
                'updated_at' => now()->subDays(2),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->completed()->create(['name' => 'Black Lotus', 'tcg' => Tcg::Magic]),
            Card::factory()->for($submission)->completed()->hourly(7200)->create(['name' => 'Sheoldred the Apocalypse', 'tcg' => Tcg::Magic]),
            Card::factory()->for($submission)->completed()->create(['name' => 'Ragavan, Nimble Pilferer', 'tcg' => Tcg::Magic]),
        ]);

        $this->collectPayment($submission, PaymentMethod::ETransfer, now()->subDays(3)->toDateString());

        Shipment::factory()->for($submission)->inbound()->create([
            ...$customer->addressAttributes(),
            'amount' => '0.00',
            'shipped_at' => now()->subDays(17)->toDateString(),
            'carrier' => ShipmentCarrier::Ups,
            'tracking_number' => '1Z999AA10123456784',
        ]);

        Shipment::factory()->for($submission)->outbound()->create([
            ...$customer->addressAttributes(),
            'amount' => '18.60',
            'shipped_at' => now()->subDays(2)->toDateString(),
            'carrier' => ShipmentCarrier::CanadaPost,
            'tracking_number' => 'CP987654321CA',
        ]);
    }

    private function completedLastMonth(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Complete,
                'notes' => 'Picked up in person.',
                'created_at' => now()->subDays(40),
                'updated_at' => now()->subDays(32),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->completed()->create(['name' => 'Jinx Alt Art', 'tcg' => Tcg::Riftbound]),
            Card::factory()->for($submission)->completed()->create(['name' => 'Ahri Champion', 'tcg' => Tcg::Riftbound]),
        ]);

        $this->collectPayment($submission, PaymentMethod::Cash, now()->subDays(32)->toDateString());

        Shipment::factory()->for($submission)->outbound()->create([
            'amount' => '0.00',
            'shipped_at' => now()->subDays(32)->toDateString(),
            'carrier' => null,
            'tracking_number' => null,
            'reference' => 'Picked up at the shop',
        ]);
    }

    private function completedWithManualFee(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Complete,
                'notes' => 'Quoted a custom rate for the Gretzky.',
                'created_at' => now()->subDays(12),
                'updated_at' => now()->subDays(1),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->completed()->manualFee(120)->create(['name' => 'Wayne Gretzky Upper Deck', 'tcg' => Tcg::Sports]),
            Card::factory()->for($submission)->completed()->create(['name' => 'Shohei Ohtani Rookie', 'tcg' => Tcg::Sports]),
        ]);

        $this->collectPayment($submission, PaymentMethod::Card, now()->subDays(1)->toDateString(), 'VISA-4421');

        Shipment::factory()->for($submission)->inbound()->create([
            ...$customer->addressAttributes(),
            'amount' => '11.40',
            'shipped_at' => now()->subDays(11)->toDateString(),
            'carrier' => ShipmentCarrier::Fedex,
            'tracking_number' => 'FX7711223344',
        ]);

        Shipment::factory()->for($submission)->outbound()->create([
            ...$customer->addressAttributes(),
            'amount' => '16.10',
            'shipped_at' => now()->subDay()->toDateString(),
            'carrier' => ShipmentCarrier::Fedex,
            'tracking_number' => 'FX9988776655',
        ]);
    }

    private function cancelled(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::Cancelled,
                'notes' => 'Customer decided to grade as-is.',
                'created_at' => now()->subDays(20),
                'updated_at' => now()->subDays(19),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->create(['name' => 'Custom Artwork Card', 'tcg' => Tcg::Other]),
        ]);
    }

    private function repeatCustomerJob(Team $team, User $user, Customer $customer, BusinessSettings $settings): void
    {
        $submission = Submission::factory()
            ->for($team)
            ->for($customer)
            ->create([
                'user_id' => $user->id,
                'status' => SubmissionStatus::InProgress,
                'notes' => 'Second batch from Ash. Same shipping address.',
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subHours(2),
            ]);

        $this->addCards($submission, $settings, [
            Card::factory()->for($submission)->completed()->create(['name' => 'Umbreon VMAX Alt Art', 'tcg' => Tcg::Pokemon]),
            Card::factory()->for($submission)->inProgress()->create(['name' => 'Gengar VMAX', 'tcg' => Tcg::Pokemon]),
        ]);
    }

    private function publishCustomerUpdate(Card $card, CustomerCardStatus $status, ?string $stepsTaken, ?string $discussion): void
    {
        $card->customerUpdate()->updateOrCreate(
            [],
            [
                'status' => $status,
                'steps_taken' => $stepsTaken,
                'discussion' => $discussion,
            ],
        );
    }

    /**
     * @param  list<Card>  $cards
     */
    private function addCards(Submission $submission, BusinessSettings $settings, array $cards): void
    {
        Collection::make($cards)->each(function (Card $card) use ($settings) {
            $card->applyShopRate($settings);
            $card->save();
        });
    }

    /**
     * Older paid jobs so the payments list and chart cover the year, not only this month.
     *
     * @param  array<string, Customer>  $customers
     */
    private function paymentHistory(Team $team, User $user, array $customers, BusinessSettings $settings): void
    {
        $rows = [
            ['misty', 'Starmie', Tcg::Pokemon, PaymentMethod::Venmo, '45.00', 2, 8, 'VENMO-104'],
            ['brock', 'Onix', Tcg::Pokemon, PaymentMethod::Cash, '35.00', 3, 3, null],
            ['serena', 'Elsa Spirit of Winter', Tcg::Lorcana, PaymentMethod::ETransfer, '90.00', 4, 14, 'ET-8841'],
            ['gary', 'Jinx Alt Art', Tcg::Riftbound, PaymentMethod::Card, '120.00', 5, 2, 'VISA-2201'],
            ['cynthia', 'Black Lotus', Tcg::Magic, PaymentMethod::BankTransfer, '250.00', 6, 19, 'WIRE-19'],
            ['dawn', 'Shohei Ohtani Rookie', Tcg::Sports, PaymentMethod::CashApp, '40.00', 7, 11, 'CA-77'],
            ['ash', 'Charizard Base', Tcg::Pokemon, PaymentMethod::Zelle, '75.00', 8, 5, 'ZELLE-5'],
            ['misty', 'Boa Hancock SP', Tcg::OnePiece, PaymentMethod::Check, '60.00', 9, 21, '1044'],
            ['oak', 'Custom Token', Tcg::Other, PaymentMethod::Other, '20.00', 10, 9, null],
            ['brock', 'Dark Magician', Tcg::YuGiOh, PaymentMethod::Cash, '35.00', 11, 16, null],
            ['gary', 'Shanks Parallel', Tcg::OnePiece, PaymentMethod::Card, '80.00', 14, 12, 'VISA-0612'],
            ['dawn', 'Pikachu', Tcg::Pokemon, PaymentMethod::Venmo, '48.00', 16, 3, 'VENMO-1603'],
        ];

        foreach ($rows as [$customer, $card, $tcg, $method, $amount, $monthsAgo, $day, $reference]) {
            $paidAt = now()->subMonthsNoOverflow($monthsAgo)->setDay($day)->startOfDay();

            $submission = Submission::factory()
                ->for($team)
                ->for($customers[$customer])
                ->create([
                    'user_id' => $user->id,
                    'status' => SubmissionStatus::Complete,
                    'notes' => null,
                    'created_at' => $paidAt->copy()->subDays(4),
                    'updated_at' => $paidAt,
                ]);

            $this->addCards($submission, $settings, [
                Card::factory()->for($submission)->completed()->manualFee((float) $amount)->create([
                    'name' => $card,
                    'tcg' => $tcg,
                ]),
            ]);

            $this->collectPayment($submission, $method, $paidAt->toDateString(), $reference, $amount);
        }
    }

    private function collectPayment(Submission $submission, PaymentMethod $method, string $paidAt, ?string $reference = null, ?string $amount = null): void
    {
        $amount ??= number_format((float) $submission->cards()->sum('estimated_fee'), 2, '.', '');

        Payment::factory()->for($submission)->create([
            'amount' => $amount === '0.00' ? '105.00' : $amount,
            'paid_at' => $paidAt,
            'method' => $method,
            'reference' => $reference,
        ]);
    }

    private function oneOffPayments(Team $team): void
    {
        Payment::factory()->oneOff()->for($team)->create([
            'amount' => '12.00',
            'paid_at' => now()->subDays(3)->toDateString(),
            'method' => PaymentMethod::Cash,
            'note' => 'Sleeve and toploader sale',
            'reference' => null,
        ]);

        Payment::factory()->oneOff()->for($team)->create([
            'amount' => '40.00',
            'paid_at' => now()->subDays(20)->toDateString(),
            'method' => PaymentMethod::ETransfer,
            'note' => 'Rush fee paid before the job was opened',
            'reference' => 'ET-ONE',
        ]);
    }

    private function expenses(Team $team, User $user): void
    {
        $rows = [
            ['Microfiber cloths', '22.50', ExpenseCategory::Supplies, now()->subDays(4)->toDateString(), 'Costco pack'],
            ['Card sleeves (100ct)', '18.99', ExpenseCategory::Supplies, now()->subDays(28)->toDateString(), null],
            ['Canada Post labels', '64.20', ExpenseCategory::Shipping, now()->subDays(2)->toDateString(), null],
            ['Bubble mailers', '31.10', ExpenseCategory::Shipping, now()->subDays(35)->toDateString(), null],
            ['Heat press', '289.00', ExpenseCategory::Equipment, now()->subDays(45)->toDateString(), 'Replaced the old plates'],
            ['Ring light', '79.99', ExpenseCategory::Equipment, now()->subDays(8)->toDateString(), null],
            ['Adobe Creative Cloud', '29.99', ExpenseCategory::Software, now()->toDateString(), null],
            ['Instagram ads', '85.00', ExpenseCategory::Marketing, now()->subDays(6)->toDateString(), 'New customer promo'],
            ['Card show table fee', '150.00', ExpenseCategory::Marketing, now()->subDays(38)->toDateString(), 'Toronto show'],
            ['Studio rent share', '400.00', ExpenseCategory::Other, now()->startOfMonth()->toDateString(), null],
        ];

        foreach ($rows as [$description, $amount, $category, $occurredAt, $notes]) {
            Expense::factory()->for($team)->create([
                'user_id' => $user->id,
                'description' => $description,
                'amount' => $amount,
                'category' => $category,
                'occurred_at' => $occurredAt,
                'notes' => $notes,
            ]);
        }
    }
}

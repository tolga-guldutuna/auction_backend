<?php

namespace Tests\Feature;

use App\AuctionProducts;
use App\Bids;
use App\Providers\AppServiceProvider;
use App\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AuctionTest extends TestCase
{
    use DatabaseMigrations;

    private function product(User $seller, $end = '+1 day', array $values = [])
    {
        $product = new AuctionProducts();
        $values += [
            'user_id' => $seller->id,
            'product_name' => 'lamp',
            'minimal_price' => 200,
            'end_date_time' => date('Y-m-d H:i', strtotime($end)),
            'picture' => 'lamp.png',
            'description' => 'Synthetic',
            'approved' => 1,
        ];
        foreach ($values as $name => $value) {
            $product->$name = $value;
        }
        $product->save();
        return $product;
    }

    public function testLoginReturnsTheUserWhoLoggedIn()
    {
        $this->artisan('passport:install');
        factory(User::class)->create(['email' => 'first@example.test']);
        factory(User::class)->create(['email' => 'second@example.test']);

        $response = $this->postJson('/api/login', ['email' => 'second@example.test', 'password' => 'secret']);

        $response->assertStatus(200);
        $user = $response->json()['user'];
        $this->assertSame('second@example.test', $user['email']);
        $this->assertSame(['firstname', 'lastname', 'email'], array_keys($user));
    }

    public function testLoginRejectsAWrongPassword()
    {
        factory(User::class)->create(['email' => 'first@example.test']);
        $this->postJson('/api/login', ['email' => 'first@example.test', 'password' => 'incorrect'])
            ->assertStatus(401);
    }

    public function testListShowsOnlyOpenApprovedAuctionsOfOtherUsers()
    {
        $seller = factory(User::class)->create();
        $buyer = factory(User::class)->create();
        $open = $this->product($seller, '+2 minutes');
        $this->product($seller, '-2 minutes');
        $this->product($seller, '+1 day', ['approved' => 0]);
        $this->product($seller, '+1 day', ['sold' => 1]);
        $this->product($buyer);

        Passport::actingAs($buyer);
        $list = $this->getJson('/api/buy')->assertStatus(200)->json();

        $this->assertSame([$open->id], array_column($list, 'id'));
    }

    public function testAuctionQueriesCompareMinutesNotMonths()
    {
        // The list test alone could pass by chance, because it depends on the time of day.
        foreach (['ApiControllers/MainController', 'PublicControllers/BuyingController'] as $file) {
            $this->assertNotContains('H:m', file_get_contents(app_path("Http/Controllers/$file.php")));
        }
    }

    public function testBidMustBeatTheHighestBidAndRebidReplacesTheOldOne()
    {
        $seller = factory(User::class)->create();
        $buyer = factory(User::class)->create();
        $product = $this->product($seller);
        Passport::actingAs($buyer);
        $url = '/api/bid/'.$product->id;

        $this->postJson($url, ['price' => 199])->assertJson(['status' => 'error']);
        $this->postJson($url, ['price' => 200])->assertJson(['status' => 'success']);
        $this->postJson($url, ['price' => 209])->assertJson(['status' => 'error']);
        $this->postJson($url, ['price' => 210])->assertJson(['status' => 'success']);

        $this->assertSame(1, Bids::count());
        $this->assertEquals(210, Bids::first()->price);
    }

    public function testSellerCannotBidOnTheirOwnAuction()
    {
        $seller = factory(User::class)->create();
        $product = $this->product($seller);
        Passport::actingAs($seller);
        $this->postJson('/api/bid/'.$product->id, ['price' => 500]);
        $this->assertSame(0, Bids::count());
    }

    public function testOnlyAdminsCanApproveAuctions()
    {
        $user = factory(User::class)->create();
        $product = $this->product($user, '+1 day', ['approved' => 0]);
        $url = '/admin/auctions/'.$product->id.'/approve';

        $this->actingAs($user)->post($url);
        $this->assertFalse($product->fresh()->approved);

        $admin = factory(User::class)->create();
        $admin->user_type = 'admin';
        $admin->save();
        $this->actingAs($admin)->post($url)->assertStatus(200);
        $this->assertTrue($product->fresh()->approved);
        // The provider counts auctions at startup, before the in-memory test tables exist.
        (new AppServiceProvider($this->app))->boot();
        $this->get('/admin')->assertStatus(200);
        $this->get('/admin/auctions')->assertStatus(200);
    }

    public function testApiNeedsAToken()
    {
        $this->getJson('/api/buy')->assertStatus(401);
    }

    public function testNoRemoteDatabaseIsConfiguredByDefault()
    {
        // Boolean checks only, so a failure never prints a committed value.
        $source = file_get_contents(config_path('database.php'));
        preg_match_all("/env\('DB_HOST', '([^']*)'\)/", $source, $hosts);
        $this->assertTrue(array_unique($hosts[1]) === ['127.0.0.1'], 'DB_HOST default is not local');
        $this->assertSame(0, preg_match("/env\('DB_PASSWORD', '[^']+'\)/", $source));
    }
}

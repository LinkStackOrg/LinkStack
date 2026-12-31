<?php

namespace App\Console\Commands;

use App\Models\Button;
use App\Models\Link;
use App\Models\User;
use App\Models\UserData;
use GeoSot\EnvEditor\Facades\EnvEditor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InstallDiscret extends Command
{
    protected $signature = 'discret:install {--email=connect@discretdigital.com : Admin login e-mail, used when the account is created}';

    protected $description = 'Set up the Discret Group page: database, admin account, theme and links. Safe to run again.';

    private const HANDLE = 'discret';

    private const BIO = 'Brands that get <strong>swiped right.</strong> Creative, marketing and AI agents for founders who refuse to blend in. Islamabad × London.';

    /** Page content, top to bottom. "button" is a name from ButtonSeeder. */
    private const LINKS = [
        ['type' => 'heading', 'title' => 'Websites'],
        ['type' => 'site', 'title' => 'Discret Digital', 'link' => 'https://discretdigital.com', 'summary' => 'The creative agency. Brand, content, websites and performance marketing.'],
        ['type' => 'site', 'title' => 'Discret AI', 'link' => 'https://ai.discretdigital.com', 'summary' => 'AI agents trained on your business, for WhatsApp, your website and Instagram.'],
        ['type' => 'site', 'title' => 'Real estate marketing', 'link' => 'https://discretdigital.com/real-estate', 'summary' => 'Content, qualified leads and sales follow-up for property companies in Pakistan.'],
        ['type' => 'site', 'title' => 'Blog', 'link' => 'https://discretdigital.com/blog', 'summary' => 'Notes on brand, product and growth from the team.'],

        ['type' => 'heading', 'title' => 'Socials'],
        ['type' => 'predefined', 'button' => 'instagram', 'title' => 'Instagram', 'link' => 'https://instagram.com/discretdigital'],
        ['type' => 'predefined', 'button' => 'linkedin', 'title' => 'LinkedIn', 'link' => 'https://linkedin.com/company/discret-digital/'],
        ['type' => 'predefined', 'button' => 'facebook', 'title' => 'Facebook', 'link' => 'https://facebook.com/discretdigital'],

        ['type' => 'heading', 'title' => 'A product by Discret'],
        ['type' => 'site', 'title' => 'Raabta', 'link' => 'https://tryraabta.com', 'summary' => 'The AI receptionist for WhatsApp. Answers customers 24/7 in Urdu, Roman Urdu and English, and books appointments.'],
        ['type' => 'predefined', 'button' => 'instagram', 'title' => 'Instagram', 'link' => 'https://www.instagram.com/tryraabta'],
        ['type' => 'predefined', 'button' => 'linkedin', 'title' => 'LinkedIn', 'link' => 'https://www.linkedin.com/company/tryraabta'],
        ['type' => 'predefined', 'button' => 'facebook', 'title' => 'Facebook', 'link' => 'https://www.facebook.com/tryraabta'],
        ['type' => 'predefined', 'button' => 'youtube', 'title' => 'YouTube', 'link' => 'https://www.youtube.com/@tryraabta'],

        ['type' => 'heading', 'title' => 'Founder'],
        // "soon" shows the card without a link. Untick "Coming soon" in the admin panel once the site is live.
        ['type' => 'site', 'title' => 'Abdul Hadi Abid', 'link' => 'https://abdulhadi.discretdigital.com', 'summary' => 'Founder of Discret Group.', 'soon' => true],

        ['type' => 'heading', 'title' => 'Talk to us'],
        ['type' => 'predefined', 'button' => 'whatsapp', 'title' => 'Message us on WhatsApp', 'link' => 'https://wa.me/923115661556'],
        ['type' => 'email', 'button' => 'default email', 'title' => 'connect@discretdigital.com', 'link' => 'mailto:connect@discretdigital.com'],
    ];

    public function handle()
    {
        $this->prepareApplication();
        $user = $this->pageOwner();
        $this->links($user);
        $this->images($user);

        $this->info('The Discret Group page is ready at / and /@'.self::HANDLE);

        return self::SUCCESS;
    }

    private function prepareApplication(): void
    {
        $database = config('database.connections.sqlite.database');
        if (config('database.default') === 'sqlite' && ! file_exists($database)) {
            touch($database);
        }

        $this->call('migrate', ['--force' => true]);

        if (Button::count() === 0) {
            $this->call('db:seed', ['--class' => 'ButtonSeeder', '--force' => true]);
            $this->call('db:seed', ['--class' => 'PageSeeder', '--force' => true]);
        }

        if (empty(config('app.key'))) {
            $this->call('key:generate', ['--force' => true]);
        }

        $env = [
            'APP_NAME' => '"Discret Group"',
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'HOME_URL' => '"'.self::HANDLE.'"',
            // The stock terms, privacy and contact pages describe LinkStack, not Discret
            'DISPLAY_FOOTER' => 'false',
        ];
        foreach ($env as $key => $value) {
            EnvEditor::keyExists($key) ? EnvEditor::editKey($key, $value) : EnvEditor::addKey($key, $value);
        }

        // Tells LinkStack that the web installer is not needed
        File::put(base_path('storage/app/ISINSTALLED'), '');
        File::delete([base_path('INSTALLING'), base_path('INSTALLERLOCK')]);
        if (! file_exists(base_path('config/advanced-config.php'))) {
            File::copy(base_path('storage/templates/advanced-config.php'), base_path('config/advanced-config.php'));
        }
    }

    private function pageOwner(): User
    {
        $user = User::where('littlelink_name', self::HANDLE)->first();

        if (! $user) {
            $password = Str::random(20);
            $user = User::create([
                'name' => 'Discret Group',
                'email' => $this->option('email'),
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'littlelink_name' => self::HANDLE,
                'block' => 'no',
            ]);
            $user->role = 'admin';

            $this->warn('Admin account created. This password is shown once, so save it now:');
            $this->line('  E-mail:   '.$user->email);
            $this->line('  Password: '.$password);
        }

        $user->name = 'Discret Group';
        $user->littlelink_description = self::BIO;
        $user->theme = 'discret';
        $user->save();

        UserData::saveData($user->id, 'links-new-tab', true);

        return $user;
    }

    /** Creates or refreshes the links above. Links added in the admin panel are kept, after these. */
    private function links(User $user): void
    {
        $buttons = Button::pluck('id', 'name');
        $kept = [];

        foreach (self::LINKS as $order => $item) {
            $match = isset($item['link']) ? ['link' => $item['link']] : ['title' => $item['title']];
            $link = Link::where('user_id', $user->id)->where('type', $item['type'])->where($match)->first() ?? new Link();

            $params = ['custom_html' => in_array($item['type'], ['heading', 'site']), 'ignore_container' => false, 'include_libraries' => []];
            if (isset($item['summary'])) {
                $params['summary'] = $item['summary'];
                // An existing link keeps its own state, so a launched site is not hidden again
                $params['soon'] = $link->exists
                    ? (bool) (json_decode($link->type_params ?? '', true)['soon'] ?? false)
                    : ($item['soon'] ?? false);
            }

            $link->user_id = $user->id;
            $link->type = $item['type'];
            $link->title = $item['title'];
            $link->link = $item['link'] ?? null;
            $link->button_id = $buttons[$item['button'] ?? ($item['type'] === 'heading' ? 'heading' : 'custom')];
            $link->type_params = json_encode($params);
            $link->order = $order;
            $link->save();
            $kept[] = $link->id;
        }

        $order = count(self::LINKS);
        foreach (Link::where('user_id', $user->id)->whereNotIn('id', $kept)->orderBy('order')->get() as $link) {
            $link->order = $order++;
            $link->save();
        }
    }

    private function images(User $user): void
    {
        $assets = base_path('themes/discret/extra/custom-assets');
        if (! file_exists(base_path(findAvatar($user->id)))) {
            File::copy("$assets/avatar.png", base_path("assets/img/{$user->id}_discret.png"));
        }
        if (! file_exists(base_path('assets/linkstack/images/'.findFile('favicon')))) {
            File::copy("$assets/icon.png", base_path('assets/linkstack/images/favicon.png'));
        }
    }
}

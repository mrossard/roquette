<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Channel;
use App\Entity\Embeddable\UserPreferences;
use App\Enum\UserLocale;
use App\Enum\UserTheme;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserPreferencesTest extends TestCase
{
    #[Test]
    public function defaultsAndEnumValidation(): void
    {
        $prefs = new UserPreferences();

        static::assertSame('dark', $prefs->getTheme());
        static::assertSame(UserTheme::DARK, $prefs->getThemeEnum());
        static::assertSame('fr', $prefs->getLocale());
        static::assertSame(UserLocale::FR, $prefs->getLocaleEnum());
        static::assertTrue($prefs->isMentionNotificationsEnabled());
        static::assertSame([], $prefs->getFavoriteChannelIds());

        $prefs->setTheme('invalid')->setLocale('de');
        static::assertSame('dark', $prefs->getTheme());
        static::assertSame('fr', $prefs->getLocale());

        $prefs->setTheme(UserTheme::LIGHT)->setLocale(UserLocale::EN)->setMentionNotificationsEnabled(false);
        static::assertSame('light', $prefs->getTheme());
        static::assertSame('en', $prefs->getLocale());
        static::assertFalse($prefs->isMentionNotificationsEnabled());
    }

    #[Test]
    public function hueAndFavoriteChannelsManagement(): void
    {
        $prefs = new UserPreferences();
        $deterministicHue = $prefs->getHueForUsername('alice');
        static::assertGreaterThanOrEqual(0, $deterministicHue);
        static::assertLessThan(360, $deterministicHue);

        $prefs->setCustomHue(180);
        static::assertSame(180, $prefs->getHueForUsername('alice'));

        $channel = new Channel();
        $ref = new \ReflectionProperty(Channel::class, 'id');
        $ref->setValue($channel, 42);

        static::assertFalse($prefs->isChannelFavorite($channel));
        $prefs->addFavoriteChannel($channel)->addFavoriteChannel($channel);
        static::assertTrue($prefs->isChannelFavorite($channel));
        static::assertSame([42], $prefs->getFavoriteChannelIds());

        $prefs->removeFavoriteChannel($channel);
        static::assertFalse($prefs->isChannelFavorite($channel));
        static::assertSame([], $prefs->getFavoriteChannelIds());
    }
}

<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Entity\Channel;
use App\Enum\UserLocale;
use App\Enum\UserTheme;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Embeddable]
class UserPreferences
{
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 360)]
    private ?int $customHue = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $mentionNotificationsEnabled = true;

    #[ORM\Column(length: 10, options: ['default' => 'dark'])]
    #[Assert\Choice(choices: ['dark', 'light'])]
    private string $theme = 'dark';

    #[ORM\Column(length: 10, options: ['default' => 'fr'])]
    #[Assert\Choice(choices: ['fr', 'en'])]
    private string $locale = 'fr';

    /**
     * @var list<int>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $channelOrder = null;

    /**
     * @var list<int>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $favoriteChannelIds = null;

    public function getHueForUsername(?string $username): int
    {
        return $this->customHue ?? (abs(crc32($username ?? '')) % 360);
    }

    public function getCustomHue(): ?int
    {
        return $this->customHue;
    }

    public function setCustomHue(?int $customHue): static
    {
        $this->customHue = $customHue;

        return $this;
    }

    public function getTheme(): string
    {
        return $this->theme;
    }

    public function getThemeEnum(): UserTheme
    {
        return UserTheme::tryFrom($this->theme) ?? UserTheme::DARK;
    }

    public function setTheme(UserTheme|string $theme): static
    {
        $val = $theme instanceof UserTheme ? $theme->value : $theme;
        if (UserTheme::tryFrom($val) !== null) {
            $this->theme = $val;
        }

        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getLocaleEnum(): UserLocale
    {
        return UserLocale::tryFrom($this->locale) ?? UserLocale::FR;
    }

    public function setLocale(UserLocale|string $locale): static
    {
        $val = $locale instanceof UserLocale ? $locale->value : $locale;
        if (UserLocale::tryFrom($val) !== null) {
            $this->locale = $val;
        }

        return $this;
    }

    public function isMentionNotificationsEnabled(): bool
    {
        return $this->mentionNotificationsEnabled;
    }

    public function setMentionNotificationsEnabled(bool $mentionNotificationsEnabled): static
    {
        $this->mentionNotificationsEnabled = $mentionNotificationsEnabled;

        return $this;
    }

    /**
     * @return list<int>|null
     */
    public function getChannelOrder(): ?array
    {
        return $this->channelOrder;
    }

    /**
     * @param list<int>|null $channelOrder
     */
    public function setChannelOrder(?array $channelOrder): static
    {
        $this->channelOrder = $channelOrder;

        return $this;
    }

    /**
     * @return list<int>
     */
    public function getFavoriteChannelIds(): array
    {
        return $this->favoriteChannelIds ?? [];
    }

    /**
     * @param list<int>|null $favoriteChannelIds
     */
    public function setFavoriteChannelIds(?array $favoriteChannelIds): static
    {
        $this->favoriteChannelIds = $favoriteChannelIds;

        return $this;
    }

    public function isChannelFavorite(Channel $channel): bool
    {
        $id = $channel->getId();

        return $id !== null && in_array($id, $this->getFavoriteChannelIds(), true);
    }

    public function addFavoriteChannel(Channel $channel): static
    {
        $id = $channel->getId();
        if ($id === null) {
            return $this;
        }

        $favorites = $this->getFavoriteChannelIds();
        if (!in_array($id, $favorites, true)) {
            $favorites[] = $id;
            $this->setFavoriteChannelIds($favorites);
        }

        return $this;
    }

    public function removeFavoriteChannel(Channel $channel): static
    {
        $id = $channel->getId();
        if ($id === null) {
            return $this;
        }

        $favorites = $this->getFavoriteChannelIds();
        $key = array_search($id, $favorites, true);
        if ($key !== false) {
            unset($favorites[$key]);
            $this->setFavoriteChannelIds(array_values($favorites));
        }

        return $this;
    }
}

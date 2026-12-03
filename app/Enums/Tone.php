<?php

namespace App\Enums;

enum Tone: string
{
    case Success = 'success';
    case Warning = 'warning';
    case Danger = 'danger';
    case Info = 'info';
    case Accent = 'accent';
    case Solid = 'solid';
    case Neutral = 'neutral';

    public static function of(self|string|null $tone): ?self
    {
        return $tone instanceof self ? $tone : self::tryFrom((string) $tone);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Success => 'bg-lime-500/15 text-success',
            self::Warning => 'bg-amber-500/15 text-warning',
            self::Danger => 'bg-red-500/12 text-danger',
            self::Info => 'bg-sky-500/12 text-info',
            self::Accent => 'bg-violet-500/14 text-ink',
            self::Solid => 'bg-ink text-canvas',
            self::Neutral => 'bg-ink/7 text-ink-muted',
        };
    }

    public function alert(): string
    {
        return match ($this) {
            self::Success => 'border-lime-500/25 bg-lime-500/7',
            self::Warning => 'border-amber-500/25 bg-amber-500/7',
            self::Danger => 'border-red-500/25 bg-red-500/7',
            self::Neutral => 'border-line bg-surface-2',
            default => 'border-sky-500/25 bg-sky-500/6',
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::Success => 'text-success',
            self::Warning => 'text-warning',
            self::Danger => 'text-danger',
            self::Neutral => 'text-ink-subtle',
            default => 'text-info',
        };
    }

    public function bar(): string
    {
        return match ($this) {
            self::Success => 'bg-lime-500',
            self::Warning => 'bg-amber-500',
            self::Danger => 'bg-red-500',
            self::Info => 'bg-sky-500',
            default => 'bg-ink',
        };
    }
}

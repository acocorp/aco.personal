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
            self::Success => 'bg-ink/7 text-ink',
            self::Warning => 'bg-warning/12 text-warning',
            self::Danger => 'bg-danger/10 text-danger',
            self::Info => 'text-ink-muted ring-1 ring-inset ring-line-strong',
            self::Accent => 'text-ink ring-1 ring-inset ring-ink/30',
            self::Solid => 'bg-ink text-surface',
            self::Neutral => 'bg-ink/6 text-ink-muted',
        };
    }

    public function alert(): string
    {
        return match ($this) {
            self::Warning => 'border-warning/30 bg-warning/6',
            self::Danger => 'border-danger/30 bg-danger/5',
            self::Neutral => 'border-line bg-surface-2',
            default => 'border-line-strong bg-surface',
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::Success => 'text-ink',
            self::Warning => 'text-warning',
            self::Danger => 'text-danger',
            self::Neutral => 'text-ink-subtle',
            default => 'text-ink-muted',
        };
    }

    public function bar(): string
    {
        return match ($this) {
            self::Warning => 'bg-warning',
            self::Danger => 'bg-danger',
            self::Info => 'bg-ink-subtle',
            default => 'bg-ink',
        };
    }

    public function stroke(): string
    {
        return match ($this) {
            self::Warning => 'stroke-warning',
            self::Danger => 'stroke-danger',
            self::Info => 'stroke-ink-subtle',
            default => 'stroke-ink',
        };
    }
}

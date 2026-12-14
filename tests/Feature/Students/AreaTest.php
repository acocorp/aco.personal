<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Actions\Students\SetPassword;
use App\Enums\StudentStatus;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function studentWithAccess(User $trainer, array $attributes = [], string $password = 'senha-forte-1'): Student
{
    $student = Student::factory()->assignedTo($trainer)->create(['name' => 'João Silva', 'phone' => '(11) 98888-7777', ...$attributes]);
    $student->forceFill(['password' => $password])->save();

    return $student;
}

function areaPhase(Student $student, string $startsOn = '2026-09-22', string $name = 'Hipertrofia'): Program
{
    return app(Create::class)->handle($student, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => 30]);
}

function areaWorkout(Program $program, string $name, array $weekdays = []): Workout
{
    $workout = app(AddWorkout::class)->handle($program, $name, $weekdays);
    $workout->items()->create(['exercise_key' => 'api:squat', 'snapshot' => ['source' => 'api', 'ref' => 'squat', 'name' => 'Agachamento livre'], 'sets' => 3, 'reps' => '10']);

    return $workout;
}

function signInAs(Student $student): void
{
    Auth::logout();
    Auth::guard('student')->login($student);
}

/**
 * @return array{0: string, 1: string}
 */
function accessLinkParts(string $url): array
{
    $parts = explode('/', parse_url($url, PHP_URL_PATH));

    return [$parts[3], $parts[4]];
}

describe('signing in', function () {
    it('signs in with the e-mail, typed any way, when the student has one', function () {
        $student = studentWithAccess($this->trainer, ['phone' => null, 'email' => 'joao@example.com']);
        Auth::logout();

        Livewire::test('pages::student.login')
            ->set('contact', ' Joao@Example.COM ')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('student.home'));

        expect(auth('student')->id())->toBe($student->id);
    });

    it('signs in with the WhatsApp, typed any way, and the password', function () {
        $student = studentWithAccess($this->trainer);
        Auth::logout();

        Livewire::test('pages::student.login')
            ->set('contact', '+55 11 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('student.home'));

        expect(auth('student')->id())->toBe($student->id)
            ->and($student->fresh()->last_login_at)->not->toBeNull();
    });

    it('keeps the student out without a solved captcha, and asks for a new one', function () {
        studentWithAccess($this->trainer);
        Auth::logout();

        Livewire::test('pages::student.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile(passes: false))
            ->call('login')
            ->assertHasErrors(['captcha'])
            ->assertSet('captcha', '');

        expect(auth('student')->check())->toBeFalse();
    });

    it('refuses a wrong password, and waits after a few tries', function () {
        studentWithAccess($this->trainer);
        Auth::logout();

        foreach (range(1, 5) as $try) {
            Livewire::test('pages::student.login')
                ->set('contact', '(11) 98888-7777')
                ->set('password', 'errada-'.$try)
                ->set('captcha', turnstile())
                ->call('login')
                ->assertHasErrors(['password'])
                ->assertSet('password', '');
        }

        Livewire::test('pages::student.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasErrors(['contact']);

        expect(auth('student')->check())->toBeFalse();
    });

    it('does not open for an inactive student, one without a password or a removed one', function () {
        $inactive = studentWithAccess($this->trainer, ['name' => 'Inativo', 'phone' => '(11) 91111-1111', 'status' => StudentStatus::Inactive]);
        Student::factory()->assignedTo($this->trainer)->create(['phone' => '(11) 92222-2222']);
        studentWithAccess($this->trainer, ['phone' => '(11) 93333-3333'])->delete();
        Auth::logout();

        foreach (['(11) 91111-1111', '(11) 92222-2222', '(11) 93333-3333'] as $phone) {
            Livewire::test('pages::student.login')
                ->set('contact', $phone)
                ->set('password', 'senha-forte-1')
                ->set('captcha', turnstile())
                ->call('login')
                ->assertHasErrors(['password']);
        }

        expect(auth('student')->check())->toBeFalse()
            ->and($inactive->fresh()->last_login_at)->toBeNull();
    });

    it('lets one login pick whose workouts to see, among the profiles it opens', function () {
        $pedro = studentWithAccess($this->trainer, ['name' => 'Pedro Souza']);
        $lia = studentWithAccess($this->trainer, ['name' => 'Lia Souza']);
        studentWithAccess($this->trainer, ['name' => 'Outro Souza'], password: 'outra-senha-9');
        Auth::logout();

        Livewire::test('pages::student.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertRedirect(route('student.profiles'));

        expect(auth('student')->check())->toBeFalse();

        Livewire::test('pages::student.profiles')
            ->assertSee('Pedro Souza')
            ->assertSee('Lia Souza')
            ->assertDontSee('Outro Souza')
            ->call('choose', $lia->id)
            ->assertRedirect(route('student.home'));

        expect(auth('student')->id())->toBe($lia->id);

        Livewire::test('pages::student.profiles')->call('choose', $pedro->id + 100)->assertNotFound();
    });

    it('keeps the area behind the student login, not the personal\'s', function () {
        $this->get(route('student.home'))->assertRedirect(route('student.login'));
    });

    it('signs out only the student', function () {
        $student = studentWithAccess($this->trainer);
        Auth::guard('student')->login($student);

        $this->post(route('student.logout'))->assertRedirect(route('student.login'));

        expect(auth('student')->check())->toBeFalse()
            ->and(auth()->id())->toBe($this->trainer->id);
    });

    it('lets go of a student who became inactive or lost the access', function () {
        $student = studentWithAccess($this->trainer);
        $provider = Auth::guard('student')->getProvider();

        expect($provider->retrieveById($student->id)?->id)->toBe($student->id);

        $student->update(['status' => StudentStatus::Inactive]);
        expect($provider->retrieveById($student->id))->toBeNull();

        $student->update(['status' => StudentStatus::Active]);
        $student->forceFill(['password' => null])->save();
        expect($provider->retrieveById($student->id))->toBeNull();
    });
});

describe('the area', function () {
    it('shows today\'s workout, the current phase and the next sessions, only the student\'s', function () {
        $student = studentWithAccess($this->trainer);
        $phase = areaPhase($student);
        areaWorkout($phase, 'Pernas', [Weekday::Monday]);
        areaWorkout($phase, 'Costas e bíceps');
        Appointment::factory()->create(['student_id' => $student->id, 'starts_at' => now()->addDay()->setTime(7, 0), 'ends_at' => now()->addDay()->setTime(8, 0)]);

        $other = Student::factory()->assignedTo($this->trainer)->create(['name' => 'Outra Pessoa']);
        areaWorkout(areaPhase($other, name: 'Fase da outra'), 'Treino da outra');
        Appointment::factory()->create(['student_id' => $other->id, 'starts_at' => now()->addDay()->setTime(9, 30), 'ends_at' => now()->addDay()->setTime(10, 30)]);

        signInAs($student);

        Livewire::test('pages::student.home')
            ->assertSee('Hi, João!')
            ->assertSee('Your workouts with Ana Personal.')
            ->assertSeeHtml('data-test="student-today"')
            ->assertSee('Pernas')
            ->assertSee('Hipertrofia')
            ->assertSee('Costas e bíceps')
            ->assertSee('07:00–08:00')
            ->assertDontSee('Fase da outra')
            ->assertDontSee('Treino da outra')
            ->assertDontSee('09:30');
    });

    it('offers the trainer\'s WhatsApp only when the trainer marked it', function () {
        $student = studentWithAccess($this->trainer);
        signInAs($student);

        Livewire::test('pages::student.home')->assertDontSeeHtml('data-test="student-trainer-whatsapp"');

        $this->trainer->update(['phone' => '(11) 97777-6666', 'whatsapp' => true]);
        signInAs($student->fresh());

        Livewire::test('pages::student.home')
            ->assertSeeHtml('data-test="student-trainer-whatsapp"')
            ->assertSee('Talk to Ana on WhatsApp')
            ->assertSeeHtml('https://wa.me/5511977776666');
    });

    it('shows who prescribed the workout, with the CREF when there is one', function () {
        $student = studentWithAccess($this->trainer);
        areaWorkout(areaPhase($student), 'Pernas');
        signInAs($student);

        Livewire::test('pages::student.workout', ['label' => 'A'])
            ->assertSee('Prescribed by Ana Personal')
            ->assertDontSee('CREF');

        $this->trainer->update(['cref' => '012345-G/SP']);
        signInAs($student->fresh());

        Livewire::test('pages::student.workout', ['label' => 'A'])
            ->assertSee('Prescribed by Ana Personal')
            ->assertSee('CREF 012345-G/SP');
    });

    it('says the phase is not ready when there is none', function () {
        signInAs(studentWithAccess($this->trainer));

        Livewire::test('pages::student.home')->assertSeeHtml('data-test="student-no-phase"');
    });

    it('opens a workout of the current phase, and only those', function () {
        fakeAcoApi();
        $student = studentWithAccess($this->trainer);
        $old = areaPhase($student, startsOn: '2026-07-01', name: 'Adaptação');
        areaWorkout($old, 'A');
        areaWorkout($old, 'B');
        $oldC = areaWorkout($old, 'Treino antigo');
        $current = areaPhase($student);
        $legs = areaWorkout($current, 'Pernas');

        $other = Student::factory()->assignedTo($this->trainer)->create();
        areaWorkout(areaPhase($other), 'Treino da outra');

        signInAs($student);

        Livewire::test('pages::student.workout', ['label' => $legs->label])
            ->assertSee('Pernas')
            ->assertSee('Agachamento livre')
            ->assertSee('3 × 10');

        Livewire::test('pages::student.workout', ['label' => $oldC->label])->assertNotFound();
        Livewire::test('pages::student.workout', ['label' => 'Z'])->assertNotFound();
    });
});

describe('the access link', function () {
    it('is created on the profile, and opens the sign-up once', function () {
        $student = Student::factory()->assignedTo($this->trainer)->create(['name' => 'João Silva', 'phone' => '(11) 98888-7777']);

        $panel = Livewire::test('pages::students.access-panel', ['student' => $student])
            ->assertSeeHtml('data-test="student-access-off"')
            ->call('createLink')
            ->assertSeeHtml('data-test="student-access-url"')
            ->assertSeeHtml('data-test="student-access-whatsapp"');

        [$ulid, $token] = accessLinkParts($panel->get('link'));
        expect($ulid)->toBe($student->ulid);
        Auth::logout();

        $page = Livewire::test('pages::student.access', ['student' => $ulid, 'token' => $token])
            ->assertSee('Hi, João!')
            ->assertSeeHtml('data-test="step-about"')
            ->set('form.phone', '(11) 97777-6666')
            ->set('form.consent', true)
            ->set('form.injuries', 'no');

        foreach (range(1, 4) as $i) {
            $page->call('next')->assertHasNoErrors();
        }

        $page->set('form.password', 'minha-senha-1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="access-sent"');

        $student = Student::query()->withoutGlobalScopes()->findOrFail($student->id);
        expect($student->hasAccess())->toBeTrue()
            ->and($student->phone)->toBe('(11) 97777-6666')
            ->and($student->phone_digits)->toBe('11977776666')
            ->and(auth('student')->id())->toBe($student->id)
            ->and(SetPassword::studentFor($ulid, $token))->toBeNull();

        Auth::guard('student')->logout();
        $this->get(route('student.access', ['student' => $ulid, 'token' => $token]))->assertNotFound();
    });

    it('sets a new password when the student forgot it, and a new link cancels the old one', function () {
        $student = studentWithAccess($this->trainer);

        $first = Livewire::test('pages::students.access-panel', ['student' => $student])
            ->assertSeeHtml('data-test="student-access-on"')
            ->call('createLink')
            ->get('link');
        $second = Livewire::test('pages::students.access-panel', ['student' => $student])->call('createLink')->get('link');
        Auth::logout();

        expect(SetPassword::studentFor(...accessLinkParts($first)))->toBeNull();

        [$ulid, $token] = accessLinkParts($second);
        Livewire::test('pages::student.access', ['student' => $ulid, 'token' => $token])
            ->assertSee('Create a new password to see your workouts again.')
            ->assertSee('You sign in with (11) 98888-7777.')
            ->set('form.password', 'nova-senha-22')
            ->call('renew')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="access-sent"')
            ->assertDispatched('password-saved');
        Auth::guard('student')->logout();

        Livewire::test('pages::student.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasErrors(['password']);

        Livewire::test('pages::student.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'nova-senha-22')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertRedirect(route('student.home'));
    });

    it('opens for a week', function () {
        $student = Student::factory()->assignedTo($this->trainer)->create();
        $link = Livewire::test('pages::students.access-panel', ['student' => $student])->call('createLink')->get('link');

        $this->travel(8)->days();

        expect(SetPassword::studentFor(...accessLinkParts($link)))->toBeNull();
    });

    it('is only for who can edit the student, and only for active students', function () {
        $student = Student::factory()->assignedTo($this->trainer)->create();
        $inactive = Student::factory()->assignedTo($this->trainer)->create(['status' => StudentStatus::Inactive]);

        Livewire::test('pages::students.access-panel', ['student' => $inactive])
            ->assertSeeHtml('data-test="student-access-inactive"')
            ->assertDontSeeHtml('data-test="student-access-link"')
            ->call('createLink')
            ->assertForbidden();

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::students.access-panel', ['student' => $student])->assertForbidden();
    });

    it('ends the access: the password stops working', function () {
        $student = studentWithAccess($this->trainer);

        Livewire::test('pages::students.access-panel', ['student' => $student])
            ->call('revoke')
            ->assertSeeHtml('data-test="student-access-off"');

        expect($student->fresh()->hasAccess())->toBeFalse()
            ->and(Auth::guard('student')->getProvider()->retrieveById($student->id))->toBeNull();
    });
});

<?php

use App\Actions\Sharing\Link;
use App\Actions\Students\DescribeActivity;
use App\Actions\Students\SignUp;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Membership;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
});

/**
 * @param  array<string, mixed>  $fields
 */
function signUp(string $code, array $fields = []): Testable
{
    $page = Livewire::test('pages::shared.signup', ['code' => $code])
        ->set('form.name', 'João Silva')
        ->set('form.phone', '(11) 98888-7777')
        ->set('form.consent', true)
        ->set('form.injuries', 'no')
        ->set('form.password', 'senha-forte-1')
        ->set('form.captcha', turnstile());

    foreach ($fields as $field => $value) {
        $page->set('form.'.$field, $value);
    }

    return $page->call('save');
}

function signedUpStudent(): Student
{
    return Student::query()->withoutGlobalScopes()->sole();
}

/**
 * @return list<string>
 */
function historyOf(Student $student): array
{
    return Activity::query()
        ->where('subject_type', $student->getMorphClass())
        ->where('subject_id', $student->id)
        ->oldest('id')
        ->get()
        ->map(fn (Activity $activity) => app(DescribeActivity::class)->handle($activity))
        ->filter()
        ->values()
        ->all();
}

describe('the personal\'s link', function () {
    it('sits beside Add student on the students list', function () {
        Livewire::test('pages::students.index')
            ->assertSeeHtml('data-test="signup-link-open"')
            ->assertSeeHtml('data-test="new-student-button"')
            ->assertSee('Add student');
    });

    it('is created the first time it is opened, and stays the same after', function () {
        $membership = $this->trainer->teamMemberships()->sole();
        expect($membership->signup_code)->toBeNull();

        Livewire::test('pages::students.signup-link')
            ->call('open')
            ->assertSeeHtml('data-test="signup-link-url"');

        $code = $membership->fresh()->signup_code;
        expect($code)->toMatch('/^'.Membership::SIGNUP_CODE_PATTERN.'$/')
            ->and($membership->fresh()->signupUrl())->toBe(url('/cadastro/'.$code));

        Livewire::test('pages::students.signup-link')->call('open')->assertSee(url('/cadastro/'.$code));

        expect($membership->fresh()->signup_code)->toBe($code);
    });

    it('opens from anywhere with the open-signup-link event', function () {
        Livewire::test('pages::students.signup-link')
            ->dispatch('open-signup-link')
            ->assertSeeHtml('data-test="signup-link-url"');

        expect($this->trainer->teamMemberships()->sole()->signup_code)->not->toBeNull();
    });

    it('creates a new link that shuts the old one off', function () {
        $old = signupCodeOf($this->trainer);

        Livewire::test('pages::students.signup-link')->call('renew');

        $new = $this->trainer->teamMemberships()->sole()->signup_code;
        expect($new)->not->toBe($old);

        Auth::logout();
        $this->get('/cadastro/'.$old)->assertNotFound();
        $this->get('/cadastro/'.$new)->assertOk();
    });

    it('is one link per personal and team, and each one brings students to its own personal', function () {
        $team = $this->trainer->currentTeam;
        $bruno = User::factory()->create(['name' => 'Bruno Personal']);
        $team->members()->attach($bruno, ['role' => TeamRole::Member->value]);
        $bruno->switchTeam($team);

        $anaCode = signupCodeOf($this->trainer);
        $brunoCode = signupCodeOf($bruno);
        expect($brunoCode)->not->toBe($anaCode);

        Auth::logout();
        $this->get('/cadastro/'.$brunoCode)->assertOk()->assertSee('Bruno Personal');
        signUp($brunoCode)->assertHasNoErrors();

        expect(signedUpStudent())
            ->team_id->toBe($team->id)
            ->trainer_id->toBe($bruno->id);
    });

    it('no longer offers a link for one student on the new student form', function () {
        Livewire::test('pages::students.create')
            ->assertDontSeeHtml('data-test="student-invite"')
            ->assertDontSee('Send link to the student');
    });
});

describe('the sign-up page', function () {
    it('opens without login, with the personal\'s name, and stays out of search engines', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        $this->get('/cadastro/'.$code)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Sign up to train with Ana Personal');
    });

    it('is a 404 for a wrong code, an old per-student path, or a deleted team', function () {
        $template = ProgramTemplate::factory()->by($this->trainer)->create();
        $scheduleToken = app(Link::class)->handle($template, $this->trainer)->token;
        $code = signupCodeOf($this->trainer);
        $team = $this->trainer->currentTeam;
        Auth::logout();

        $this->get('/cadastro/'.str_repeat('x', Membership::SIGNUP_CODE_LENGTH))->assertNotFound();
        $this->get('/cadastro/'.$scheduleToken)->assertNotFound();
        $this->get('/a/'.$scheduleToken)->assertNotFound();

        $team->delete();
        $this->get('/cadastro/'.$code)->assertNotFound();
    });

    it('adds an active student to the personal\'s list', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, [
            'birthDate' => '1990-05-10',
            'goals' => ['gain_muscle'],
            'injuries' => 'no',
        ])->assertHasNoErrors()->assertSeeHtml('data-test="signup-sent"');

        $student = signedUpStudent();
        expect($student->status)->toBe(StudentStatus::Active)
            ->and($student->trainer_id)->toBe($this->trainer->id)
            ->and($student->team_id)->toBe($this->trainer->current_team_id)
            ->and($student->name)->toBe('João Silva')
            ->and($student->phone)->toBe('(11) 98888-7777')
            ->and($student->birth_date->toDateString())->toBe('1990-05-10')
            ->and($student->goals->all())->toBe([StudentGoal::GainMuscle])
            ->and($student->consent_at)->not->toBeNull()
            ->and($student->notes()->count())->toBe(0);

        $this->actingAs($this->trainer);
        Livewire::test('pages::students.index')->assertSee('João Silva');
    });

    it('signs the student in to their area, with the password they chose', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code)
            ->assertSet('form.password', '')
            ->assertSeeHtml('data-test="signup-area"');

        $student = signedUpStudent();
        expect($student->hasAccess())->toBeTrue()
            ->and(Hash::check('senha-forte-1', $student->password))->toBeTrue()
            ->and($student->phone_digits)->toBe('11988887777')
            ->and(auth('student')->id())->toBe($student->id);
    });

    it('stays open for the next student', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, ['name' => 'João Silva'])->assertHasNoErrors();
        signUp($code, ['name' => 'Maria Souza'])->assertHasNoErrors();

        expect(Student::query()->withoutGlobalScopes()->orderBy('name')->pluck('name')->all())->toBe(['João Silva', 'Maria Souza']);
        $this->get('/cadastro/'.$code)->assertOk();
    });

    it('needs the name, the WhatsApp and a password', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['code' => $code])
            ->call('save')
            ->assertHasErrors(['form.name' => 'required', 'form.phone' => 'required', 'form.password' => 'required']);

        signUp($code, ['password' => 'curta'])->assertHasErrors(['form.password']);

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('records the consent and what the student told about their health', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, [
            'birthDate' => '1990-05-10',
            'injuries' => 'yes',
            'health' => 'Dor no joelho ao agachar',
        ])->assertHasNoErrors();

        $student = signedUpStudent();
        $consent = Activity::query()->where('event', 'consent_recorded')->where('subject_id', $student->id)->sole();
        $note = $student->notes()->sole();

        expect($student->consent_at)->not->toBeNull()
            ->and($consent->causer_id)->toBeNull()
            ->and($consent->getProperty('at_signup'))->toBeTrue()
            ->and($consent->getProperty('by_guardian'))->toBeFalse()
            ->and($note->author_id)->toBeNull()
            ->and($note->body)->toBe('Told by the student at sign-up (has an injury, pain or limitation): Dor no joelho ao agachar');

        expect(Activity::query()->where('subject_id', $student->id)->get()->toJson())->not->toContain('joelho');
    });

    it('has the legal guardian authorize for a minor, without asking their name', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'consent', ['birthDate' => now()->subYears(15)->toDateString()])
            ->assertSee('I am the legal guardian')
            ->assertDontSee('Legal guardian\'s name');

        signUp($code, [
            'birthDate' => now()->subYears(15)->toDateString(),
            'injuries' => 'no',
        ])->assertHasNoErrors()
            ->assertSeeHtml('data-test="signup-sent"');

        $consent = Activity::query()->where('event', 'consent_recorded')->where('subject_id', signedUpStudent()->id)->sole();
        expect($consent->getProperty('by_guardian'))->toBeTrue()
            ->and($consent->getProperty('guardian_name'))->toBeNull()
            ->and(app(DescribeActivity::class)->handle($consent))->toBe('Health consent given at sign-up by the legal guardian');
    });

    it('asks the consent in its own step, before the health question', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'consent', ['consent' => false])
            ->assertSeeHtml('data-test="signup-consent"')
            ->assertDontSeeHtml('data-test="signup-injuries"')
            ->call('next')
            ->assertHasErrors(['form.consent' => 'accepted'])
            ->assertSee('Tick the authorization to send your sign-up.')
            ->assertSet('step', 'consent')
            ->set('form.consent', true)
            ->call('next')
            ->assertSet('step', 'health')
            ->assertSeeHtml('data-test="signup-injuries"')
            ->assertDontSeeHtml('data-test="signup-consent"');
    });

    it('records the consent even when the student has no injury, without a note', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, ['injuries' => 'no', 'health' => 'Nada'])->assertHasNoErrors();

        $student = signedUpStudent();
        expect($student->consent_at)->not->toBeNull()
            ->and($student->notes()->count())->toBe(0);
    });

    it('does not send the sign-up without the consent', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        foreach (['no', 'yes'] as $injuries) {
            signUp($code, ['injuries' => $injuries, 'consent' => false])
                ->assertHasErrors(['form.consent' => 'accepted'])
                ->assertSee('Tick the authorization to send your sign-up.')
                ->assertDontSeeHtml('data-test="signup-sent"');
        }

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'consent_recorded')->exists())->toBeFalse();
    });

    it('never records a sign-up without the consent, even past the page', function () {
        $code = signupCodeOf($this->trainer);

        expect(fn () => app(SignUp::class)->handle($code, ['name' => 'João Silva', 'phone' => '(11) 98888-7777', 'consent' => false]))
            ->toThrow(InvalidArgumentException::class);

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('moves on as soon as the student says no injury', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'health', ['injuries' => ''])
            ->assertDontSeeHtml('data-test="signup-health"')
            ->call('next')
            ->assertHasErrors(['form.injuries' => 'required'])
            ->assertSet('step', 'health')
            ->set('form.injuries', 'no')
            ->assertSet('step', 'password');
    });

    it('opens a field to tell the injury when the student says yes, and needs it', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'health', ['injuries' => ''])
            ->set('form.injuries', 'yes')
            ->assertSet('step', 'health')
            ->assertSeeHtml('data-test="signup-health"')
            ->call('next')
            ->assertHasErrors(['form.health' => 'required'])
            ->set('form.health', 'Dor no joelho ao agachar')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'password');

        signUp($code, ['injuries' => 'yes'])->assertHasErrors(['form.health' => 'required']);
        signUp($code, ['injuries' => 'maybe'])->assertHasErrors(['form.injuries']);
    });

    it('asks which one when the student ticks Other', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'goals')
            ->assertDontSeeHtml('data-test="signup-goal"')
            ->set('form.goals', ['conditioning', 'other'])
            ->assertSeeHtml('data-test="signup-goal"')
            ->call('next')
            ->assertHasErrors(['form.goal' => 'required'])
            ->assertSet('step', 'goals');

        signUp($code, ['goals' => ['conditioning', 'other']])->assertHasErrors(['form.goal' => 'required']);
        signUp($code, ['goals' => ['conditioning', 'other'], 'goal' => 'Correr uma meia maratona'])->assertHasNoErrors();

        expect(signedUpStudent())
            ->goals->all()->toBe([StudentGoal::Conditioning, StudentGoal::Other])
            ->goal->toBe('Correr uma meia maratona');
    });

    it('says the link closed when the personal replaced it while the form was open', function () {
        $code = signupCodeOf($this->trainer);
        $membership = $this->trainer->teamMemberships()->sole();
        Auth::logout();

        $page = Livewire::test('pages::shared.signup', ['code' => $code])
            ->set('form.name', 'João Silva')
            ->set('form.phone', '(11) 98888-7777')
            ->set('form.consent', true)
            ->set('form.injuries', 'no')
            ->set('form.password', 'senha-forte-1')
            ->set('form.captcha', turnstile());

        $membership->forceFill(['signup_code' => null])->save();

        $page->call('save')->assertSeeHtml('data-test="signup-closed"');
        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('tells the history the student signed up on their own, in one line', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, ['injuries' => 'yes', 'health' => 'Dor no ombro']);

        expect(historyOf(signedUpStudent()))->toBe([
            'Signed up on your sign-up link',
            'Health consent given by the student at sign-up',
        ]);
    });

    it('saves nothing without a solved captcha, and asks for a new one', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['code' => $code])
            ->set('form.name', 'João Silva')
            ->set('form.phone', '(11) 98888-7777')
            ->set('form.consent', true)
            ->set('form.injuries', 'no')
            ->set('form.password', 'senha-forte-1')
            ->set('form.captcha', turnstile(passes: false))
            ->call('save')
            ->assertHasErrors(['form.captcha'])
            ->assertSet('form.captcha', '');

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('answers a bot that fills the hidden field as if it worked, saving nothing', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, ['website' => 'https://spam.test'])
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="signup-sent"');

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and(auth('student')->check())->toBeFalse();
    });

    it('limits how many sign-ups come from one connection', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        foreach (range(1, 10) as $i) {
            signUp($code, ['name' => 'Aluno '.$i])->assertHasNoErrors();
            $this->travel(61)->seconds();
        }

        signUp($code, ['name' => 'Aluno 11'])
            ->assertHasErrors(['form'])
            ->assertSeeHtml('data-test="signup-throttled"');

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(10);
    });

    it('stops a connection that keeps sending, before asking Cloudflare about the captcha', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        $send = fn () => signupAt($code, 'password')
            ->set('form.password', 'senha-forte-1')
            ->set('form.captcha', 'turnstile-token')
            ->call('save');

        turnstile(passes: false);

        foreach (range(1, 10) as $i) {
            $send()->assertHasErrors(['form.captcha']);
        }

        $send()
            ->assertHasErrors(['form'])
            ->assertSeeHtml('data-test="signup-throttled"');

        Http::assertSentCount(10);
        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);

        $this->travel(61)->seconds();
        $send()->assertHasErrors(['form.captcha'])->assertDontSeeHtml('data-test="signup-throttled"');

        Http::assertSentCount(11);
    });

    it('stops a connection that keeps going through the steps', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        $page = Livewire::test('pages::shared.signup', ['code' => $code]);

        foreach (range(1, 60) as $i) {
            $page->call('next')->assertHasErrors(['form.name']);
        }

        $page->set('form.name', 'João Silva')
            ->set('form.phone', '(11) 98888-7777')
            ->call('next')
            ->assertSeeHtml('data-test="signup-throttled"')
            ->assertSet('step', 'about');

        $this->travel(61)->seconds();
        $page->call('next')->assertHasNoErrors()->assertSet('step', 'goals');
    });
});

describe('the sign-up steps', function () {
    it('checks each step before the next, and keeps what was typed going back', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['code' => $code])
            ->assertSet('step', 'about')
            ->assertSeeHtml('data-test="signup-step-about"')
            ->assertSee('Step 1 of 5')
            ->assertDontSeeHtml('data-test="signup-back"')
            ->call('next')
            ->assertHasErrors(['form.name' => 'required', 'form.phone' => 'required'])
            ->assertSet('step', 'about')
            ->set('form.name', 'João Silva')
            ->set('form.phone', '(11) 98888-7777')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'goals')
            ->assertSee('Step 2 of 5')
            ->assertSeeHtml('data-test="goal-picker"')
            ->call('back')
            ->assertSet('step', 'about')
            ->assertSet('form.name', 'João Silva');
    });

    it('brings the student back to the step with the problem when sending fails', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'password')
            ->set('form.name', '')
            ->set('form.password', 'senha-forte-1')
            ->set('form.captcha', turnstile())
            ->call('save')
            ->assertHasErrors(['form.name' => 'required'])
            ->assertSet('step', 'about')
            ->assertSeeHtml('data-test="signup-name"');

        expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('ends on the password, with a suggestion the device can save with the WhatsApp', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signupAt($code, 'password')
            ->assertSeeHtml('data-test="new-password-suggest"')
            ->assertSeeHtml('autocomplete="new-password"')
            ->assertSeeHtml('autocomplete="username" value="(11) 98888-7777"')
            ->assertSeeHtml('data-test="signup-send"');
    });

    it('tells the device to keep the password only once the student exists', function () {
        $code = signupCodeOf($this->trainer);
        Auth::logout();

        signUp($code, ['website' => 'https://spam.test'])->assertNotDispatched('password-saved');
        signUp($code, ['injuries' => 'yes'])->assertNotDispatched('password-saved');
        signUp($code)->assertDispatched('password-saved');
    });
});

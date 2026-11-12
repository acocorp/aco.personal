<?php

use App\Actions\Sharing\ShareResource;
use App\Actions\Students\DescribeActivity;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->personal = User::factory()->create(['name' => 'Ana Personal']));
});

function inviteStudent(string $name = 'João Silva', string $phone = ''): Student
{
    Livewire::test('pages::students.create')
        ->set('name', $name)
        ->set('phone', $phone)
        ->call('invite')
        ->assertHasNoErrors();

    return Student::query()->where('name', $name)->sole();
}

function signupToken(Student $student): string
{
    return $student->shareLinks()->latest('id')->firstOrFail()->token;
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

describe('sending the link', function () {
    it('creates the student awaiting sign-up, with a link that opens for a week', function () {
        $student = inviteStudent('João Silva', '(11) 98888-7777');
        $link = $student->shareLinks()->sole();

        expect($student->status)->toBe(StudentStatus::Invited)
            ->and($student->phone)->toBe('(11) 98888-7777')
            ->and($student->consent_at)->toBeNull()
            ->and($link->expires_at->diffInHours(now()->addDays(ShareLink::SIGNUP_LIFETIME_DAYS), true))->toBeLessThan(1)
            ->and($link->url())->toBe(route('shared.signup', $link->token));
    });

    it('needs only the name', function () {
        Livewire::test('pages::students.create')->call('invite')->assertHasErrors(['name' => 'required']);

        expect(Student::query()->count())->toBe(0);
    });

    it('shows the link on the profile, and a new one once it expired', function () {
        $student = inviteStudent();
        $old = signupToken($student);

        Livewire::test('pages::students.signup-link', ['student' => $student])
            ->assertSeeHtml('data-test="signup-link-url"')
            ->assertSee(route('shared.signup', $old));

        $this->travel(ShareLink::SIGNUP_LIFETIME_DAYS + 1)->days();

        Livewire::test('pages::students.signup-link', ['student' => $student])
            ->assertSeeHtml('data-test="signup-link-expired"')
            ->call('renew')
            ->assertSeeHtml('data-test="signup-link-url"');

        expect(signupToken($student))->not->toBe($old);
        $this->get('/a/'.$old)->assertNotFound();
        $this->get('/a/'.signupToken($student))->assertOk();
    });

    it('cancels the invite: the student leaves and the link stops working', function () {
        $student = inviteStudent();
        $token = signupToken($student);

        Livewire::test('pages::students.signup-link', ['student' => $student])->call('cancel');

        expect(Student::query()->find($student->id))->toBeNull();
        $this->get('/a/'.$token)->assertNotFound();
    });

    it('keeps an invited student in the default list, with the badge', function () {
        inviteStudent('João Silva');

        Livewire::test('pages::students.index')
            ->assertSee('João Silva')
            ->assertSee('Awaiting sign-up');
    });

    it('keeps the student invited when the personal edits them, without offering the status', function () {
        $student = inviteStudent();

        Livewire::test('pages::students.edit', ['student' => $student])
            ->assertDontSee('Inactive students leave the lists')
            ->set('goal', 'Correr 5 km')
            ->call('save')
            ->assertHasNoErrors();

        expect($student->fresh())
            ->status->toBe(StudentStatus::Invited)
            ->goal->toBe('Correr 5 km');
    });

    it('never lets the personal set Invited by hand', function () {
        $student = Student::factory()->ownedBy($this->personal)->create();

        Livewire::test('pages::students.edit', ['student' => $student])
            ->set('status', StudentStatus::Invited->value)
            ->call('save')
            ->assertHasErrors(['status']);
    });

    it('is not offered to a personal of another team', function () {
        $student = inviteStudent();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.signup-link', ['student' => $student])->assertForbidden();
    });
});

describe('the sign-up page', function () {
    it('opens without login, with what the personal typed, and keeps the token private', function () {
        $token = signupToken(inviteStudent('João Silva', '(11) 98888-7777'));
        Auth::logout();

        $this->get('/a/'.$token)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Hi, João!')
            ->assertSee('Ana Personal')
            ->assertSee('(11) 98888-7777');
    });

    it('is a 404 for a wrong token or a schedule link', function () {
        $template = ProgramTemplate::factory()->by($this->personal)->create();
        $scheduleToken = app(ShareResource::class)->handle($template, $this->personal)->token;
        Auth::logout();

        $this->get('/a/'.str_repeat('x', ShareLink::TOKEN_LENGTH))->assertNotFound();
        $this->get('/a/'.$scheduleToken)->assertNotFound();
    });

    it('completes the sign-up without consent, keeping nothing about health', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('birthDate', '1990-05-10')
            ->set('goals', ['gain_muscle'])
            ->set('injuries', 'yes')
            ->set('health', 'Dor no joelho')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="signup-sent"');

        $student->refresh();
        expect($student->status)->toBe(StudentStatus::Active)
            ->and($student->birth_date->toDateString())->toBe('1990-05-10')
            ->and($student->goals->all())->toBe([StudentGoal::GainMuscle])
            ->and($student->consent_at)->toBeNull()
            ->and($student->notes()->count())->toBe(0);

        $this->get('/a/'.$token)->assertNotFound();
    });

    it('records the consent and what the student told about their health', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('birthDate', '1990-05-10')
            ->set('injuries', 'yes')
            ->set('consent', true)
            ->set('health', 'Dor no joelho ao agachar')
            ->call('save')
            ->assertHasNoErrors();

        $student->refresh();
        $consent = Activity::query()->where('event', 'consent_recorded')->where('subject_id', $student->id)->sole();
        $note = $student->notes()->sole();

        expect($student->consent_at)->not->toBeNull()
            ->and($consent->causer_id)->toBeNull()
            ->and($consent->getProperty('at_signup'))->toBeTrue()
            ->and($consent->getProperty('by_guardian'))->toBeFalse()
            ->and($note->author_id)->toBeNull()
            ->and($note->body)->toBe('Told by the student at sign-up (has an injury, pain or limitation): Dor no joelho ao agachar');

        // The health text stays in the encrypted note, never in the history.
        expect(Activity::query()->where('subject_id', $student->id)->get()->toJson())->not->toContain('joelho');
    });

    it('asks a minor for the legal guardian who consents', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        $page = Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('birthDate', now()->subYears(15)->toDateString())
            ->set('injuries', 'yes')
            ->assertSee('I am the legal guardian')
            ->set('consent', true)
            ->call('save')
            ->assertHasErrors(['guardianName' => 'required']);

        $page->set('guardianName', 'Maria Silva')->call('save')->assertHasNoErrors();

        $consent = Activity::query()->where('event', 'consent_recorded')->where('subject_id', $student->id)->sole();
        expect($consent->getProperty('by_guardian'))->toBeTrue()
            ->and($consent->getProperty('guardian_name'))->toBe('Maria Silva');
    });

    it('works once: a form left open says the link closed', function () {
        $token = signupToken(inviteStudent());
        Auth::logout();

        $first = Livewire::test('pages::shared.signup', ['token' => $token]);
        $second = Livewire::test('pages::shared.signup', ['token' => $token]);

        $first->call('save')->assertSeeHtml('data-test="signup-sent"');
        $second->call('save')->assertSeeHtml('data-test="signup-closed"');
    });

    it('records nothing about health when the answer is no, even with the consent ticked', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('injuries', 'no')
            ->assertDontSeeHtml('data-test="signup-consent"')
            ->set('consent', true)
            ->set('health', 'Nada')
            ->call('save')
            ->assertHasNoErrors();

        expect($student->fresh()->consent_at)->toBeNull()
            ->and($student->notes()->count())->toBe(0);
    });

    it('asks the consent before the details, and keeps a not sure without them', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('injuries', 'unsure')
            ->assertSeeHtml('data-test="signup-consent"')
            ->assertDontSeeHtml('data-test="signup-health"')
            ->set('consent', true)
            ->assertSeeHtml('data-test="signup-health"')
            ->call('save')
            ->assertHasNoErrors();

        expect($student->notes()->sole()->body)->toBe('Told by the student at sign-up: not sure about an injury, pain or limitation.');
    });

    it('asks which one when the student ticks Other', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->assertDontSeeHtml('data-test="signup-goal"')
            ->set('goals', ['conditioning', 'other'])
            ->assertSeeHtml('data-test="signup-goal"')
            ->call('save')
            ->assertHasErrors(['goal' => 'required'])
            ->set('goal', 'Correr uma meia maratona')
            ->call('save')
            ->assertHasNoErrors();

        expect($student->fresh())
            ->goals->all()->toBe([StudentGoal::Conditioning, StudentGoal::Other])
            ->goal->toBe('Correr uma meia maratona');
    });

    it('tells the history what happened, without a status change line', function () {
        $student = inviteStudent();
        $token = signupToken($student);
        Auth::logout();

        Livewire::test('pages::shared.signup', ['token' => $token])
            ->set('injuries', 'unsure')
            ->set('consent', true)
            ->call('save');

        expect(historyOf($student))->toBe([
            'Sign-up link sent to the student',
            'Sign-up completed by the student',
            'Health consent given by the student at sign-up',
        ]);
    });
});

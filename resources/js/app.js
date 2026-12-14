import acoAvatarInput from './aco/avatar-input';
import acoClock from './aco/clock';
import registerConfirm from './aco/confirm';
import acoDateInput from './aco/date-input';
import registerNewPassword from './aco/new-password';
import acoReorderList from './aco/reorder-list';
import acoStepper from './aco/stepper';
import acoTimer from './aco/timer';
import acoTurnstile from './aco/turnstile';

registerConfirm();
registerNewPassword();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('acoAvatarInput', acoAvatarInput);
    window.Alpine.data('acoClock', acoClock);
    window.Alpine.data('acoDateInput', acoDateInput);
    window.Alpine.data('acoReorderList', acoReorderList);
    window.Alpine.data('acoStepper', acoStepper);
    window.Alpine.data('acoTimer', acoTimer);
    window.Alpine.data('acoTurnstile', acoTurnstile);
});

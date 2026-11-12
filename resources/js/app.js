import registerConfirm from './aco/confirm';
import acoReorderList from './aco/reorder-list';
import acoStepper from './aco/stepper';

registerConfirm();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('acoReorderList', acoReorderList);
    window.Alpine.data('acoStepper', acoStepper);
});

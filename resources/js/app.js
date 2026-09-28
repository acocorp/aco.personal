import registerConfirm from './kronofit/confirm';
import kfReorderList from './kronofit/reorder-list';
import kfStepper from './kronofit/stepper';

registerConfirm();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('kfReorderList', kfReorderList);
    window.Alpine.data('kfStepper', kfStepper);
});

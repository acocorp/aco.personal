import labCombobox from './lab/combobox';
import labNumberStepper from './lab/number-stepper';
import labReorderList from './lab/reorder-list';
import labSegmentedControl from './lab/segmented-control';
import labToggleSwitch from './lab/toggle-switch';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('labCombobox', labCombobox);
    window.Alpine.data('labNumberStepper', labNumberStepper);
    window.Alpine.data('labReorderList', labReorderList);
    window.Alpine.data('labSegmentedControl', labSegmentedControl);
    window.Alpine.data('labToggleSwitch', labToggleSwitch);
});

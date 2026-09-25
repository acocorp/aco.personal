// Ported from xevrion/ui-lab (toggle-switch), MIT © 2026 Yash Bavadiya.
//
// Pressed, the knob leans into the direction it will travel; released, it
// travels with a little overshoot that sells it as a physical thing.
// Dragging the knob is not ported: a tap, the label, Space and Enter toggle.

export default () => ({
    checked: false,
    pressed: false,

    toggle() {
        this.checked = !this.checked;
    },
});

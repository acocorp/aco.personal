<flux:input
    type="tel"
    inputmode="tel"
    placeholder="(11) 99999-9999"
    mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
    :attributes="$attributes"
/>

/*
 * LTP Payments for WooCommerce: el método de pago en el checkout por bloques.
 * Estilos en assets/css/checkout.css (clases .lp-wc*). El mismo diseño que el checkout clásico (Gateway::payment_fields).
 */
(function () {
    if (!window.wc || !window.wc.wcBlocksRegistry || !window.wp || !window.wp.element) {
        return;
    }

    const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
    const { createElement: h, useState, useEffect, useRef } = window.wp.element;
    const { getSetting } = window.wc.wcSettings || { getSetting: () => ({}) };
    const { decodeEntities } = window.wp.htmlEntities || { decodeEntities: (s) => s };
    const { __ } = window.wp.i18n || { __: (s) => s };

    const settings = getSetting('ltp_payments_data', {});
    const title = decodeEntities(settings.title || 'LatinPay');
    const description = decodeEntities(settings.description || '');
    const logoUrl = settings.logo_url || '';
    const D = 'ltp-payments-for-woocommerce';

    const rawPolicy = settings.document_policy && typeof settings.document_policy === 'object' ? settings.document_policy : {};
    const policyMode = rawPolicy.mode === 'optional' || rawPolicy.mode === 'required_above' ? rawPolicy.mode : 'required';
    const policyLimits = rawPolicy.limits && typeof rawPolicy.limits === 'object' ? rawPolicy.limits : {};
    const isRequired = policyMode === 'required';

    const CURRENCY_PREFIX = { PEN: 'S/', USD: 'US$' };
    const storeCurrency = ((getSetting('currency', {}) || {}).code || '').toUpperCase();
    const formatLimit = (currency, amount) => (CURRENCY_PREFIX[currency] || currency) + ' ' + amount;
    const thresholdText = (() => {
        if (policyMode !== 'required_above') {
            return '';
        }
        const entries = storeCurrency && Object.prototype.hasOwnProperty.call(policyLimits, storeCurrency)
            ? [[storeCurrency, policyLimits[storeCurrency]]]
            : Object.entries(policyLimits);
        if (entries.length === 0) {
            return '';
        }
        const formatted = entries.map(([currency, amount]) => formatLimit(String(currency).toUpperCase(), String(amount))).join(' / ');
        return __('obligatorio si tu compra supera %s', D).replace('%s', formatted);
    })();

    // Tipos de documento del pagador (códigos de LatinPay): solo guían al cliente; el servidor vuelve a validar.
    const TYPES = [
        { value: '1', label: 'DNI', max: 8, digits: true, pattern: /^\d{8}$/, placeholder: '71234567', error: __('El DNI tiene 8 dígitos.', D) },
        { value: '6', label: 'RUC', max: 11, digits: true, pattern: /^(10|15|17|20)\d{9}$/, placeholder: '20601234567', error: __('El RUC tiene 11 dígitos y empieza con 10, 15, 17 o 20.', D) },
        { value: '4', label: __('Carné de extranjería', D), short: 'CE', max: 12, digits: false, pattern: /^[A-Z0-9]{8,12}$/, placeholder: '001234567', error: __('El carné de extranjería tiene de 8 a 12 letras o números.', D) },
    ];
    const typeOf = (value) => TYPES.find((t) => t.value === value) || TYPES[0];
    const clean = (type, raw) => {
        const text = String(raw || '').toUpperCase();
        return (type.digits ? text.replace(/\D+/g, '') : text.replace(/[^A-Z0-9]+/g, '')).slice(0, type.max);
    };

    const Content = (props) => {
        const { eventRegistration, emitResponse } = props;
        const { onPaymentSetup } = eventRegistration || {};
        const [docType, setDocType] = useState('1');
        const [docNumber, setDocNumber] = useState('');
        const [touched, setTouched] = useState(false);
        const inputRef = useRef(null);
        const type = typeOf(docType);
        const trimmedNumber = docNumber.trim();
        const isEmpty = trimmedNumber === '';
        const valid = isEmpty ? !isRequired : type.pattern.test(docNumber);
        const showError = touched && !valid;

        useEffect(() => {
            if (!onPaymentSetup) {
                return undefined;
            }

            const unsubscribe = onPaymentSetup(async () => {
                // En optional y required_above no se recalcula en vivo: vacío pasa al servidor.
                if (isEmpty && !isRequired) {
                    return {
                        type: emitResponse ? emitResponse.responseTypes.SUCCESS : 'success',
                        meta: { paymentMethodData: { ltp_payments_document_type: '', ltp_payments_document_number: '' } },
                    };
                }

                if (!type.pattern.test(docNumber)) {
                    setTouched(true);
                    if (inputRef.current) {
                        inputRef.current.focus();
                    }
                    return {
                        type: emitResponse ? emitResponse.responseTypes.ERROR : 'error',
                        message: isEmpty ? __('Ingresa tu número de documento para pagar con LatinPay.', D) : type.error,
                    };
                }

                return {
                    type: emitResponse ? emitResponse.responseTypes.SUCCESS : 'success',
                    meta: { paymentMethodData: { ltp_payments_document_type: docType, ltp_payments_document_number: docNumber } },
                };
            });

            return () => {
                if (typeof unsubscribe === 'function') {
                    unsubscribe();
                }
            };
        }, [onPaymentSetup, emitResponse, docType, docNumber]);

        const chooseType = (value) => {
            setDocType(value);
            setDocNumber((current) => clean(typeOf(value), current));
            setTouched(false);
        };

        // Mismos componentes que los campos nativos del checkout («País / Región», «Población»): se ven como el resto del
        // formulario con cualquier tema.
        const [focused, setFocused] = useState(false);
        const inputClass = ['wc-block-components-text-input', 'lp-wc__number'];
        if (focused || docNumber !== '') {
            inputClass.push('is-active');
        }
        if (showError) {
            inputClass.push('has-error');
        }

        return h('div', { className: 'lp-wc' },
            description ? h('p', { className: 'lp-wc__desc' }, description) : null,
            h('div', { className: 'lp-wc__row' },
                h('div', { className: 'wc-blocks-components-select lp-wc__type' },
                    h('div', { className: 'wc-blocks-components-select__container' },
                        h('label', { htmlFor: 'ltp-payments-document-type', className: 'wc-blocks-components-select__label' }, __('Documento', D)),
                        h('select', {
                            id: 'ltp-payments-document-type',
                            className: 'wc-blocks-components-select__select',
                            size: 1,
                            value: docType,
                            onChange: (e) => chooseType(e.target.value),
                        }, TYPES.map((t) => h('option', { key: t.value, value: t.value }, t.label))),
                        h('svg', { viewBox: '0 0 24 24', width: 24, height: 24, className: 'wc-blocks-components-select__expand', 'aria-hidden': 'true', focusable: 'false' },
                            h('path', { d: 'M17.5 11.6L12 16l-5.5-4.4.9-1.2L12 14l4.5-3.6 1 1.2z' })
                        )
                    )
                ),
                h('div', { className: inputClass.join(' ') },
                    h('input', {
                        id: 'ltp-payments-document-number',
                        ref: inputRef,
                        type: 'text',
                        inputMode: type.digits ? 'numeric' : 'text',
                        autoComplete: 'off',
                        autoCapitalize: 'characters',
                        spellCheck: false,
                        maxLength: type.max,
                        required: isRequired,
                        value: docNumber,
                        'aria-label': __('Número de documento', D),
                        'aria-invalid': showError ? 'true' : 'false',
                        'aria-describedby': showError ? 'ltp-payments-document-error' : undefined,
                        onChange: (e) => setDocNumber(clean(type, e.target.value)),
                        onFocus: () => setFocused(true),
                        onBlur: () => {
                            setFocused(false);
                            setTouched(docNumber !== '');
                        },
                    }),
                    h('label', { htmlFor: 'ltp-payments-document-number' }, __('Número de', D) + ' ' + (type.short || type.label) + (policyMode === 'optional' ? ' ' + __('(opcional)', D) : '')),
                    showError
                        ? h('div', { className: 'wc-block-components-validation-error', role: 'alert' }, h('p', { id: 'ltp-payments-document-error' }, type.error))
                        : null
                )
            ),
            policyMode === 'required_above' && thresholdText !== ''
                ? h('p', { className: 'lp-wc__hint' }, thresholdText)
                : null
        );
    };

    const Label = () => h('span', { className: 'lp-wc-label' },
        h('span', { className: 'lp-wc-label__text' }, title),
        logoUrl ? h('img', { className: 'lp-wc-label__logo', src: logoUrl, alt: 'LatinPay', width: 108, height: 22 }) : null
    );

    registerPaymentMethod({
        name: 'ltp_payments',
        label: h(Label, null),
        content: h(Content, null),
        edit: h(Content, null),
        canMakePayment: () => settings.is_available === true,
        ariaLabel: title,
        supports: { features: settings.supports || ['products'] },
    });
})();

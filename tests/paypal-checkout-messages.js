// Run: node tests/paypal-checkout-messages.js
// The PayPal checkout (PPCP) button script shows the server's error messages to the buyer, and sends the buyer to the
// Thank You page after the payment, also when PayPal holds the payment as pending. Runs the actual PHP-generated script.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const vm = require('node:vm');
const html = execFileSync('php', [path.join(__dirname, 'fixtures/paypal-render.php'), '1'], {encoding: 'utf8'});
const source = html.match(/<script type="text\/javascript">([\s\S]*?)<\/script>/)[1];
// Renders the PayPal button of cart 1, with the server answering every AJAX request with serverResponse.
function checkout(serverResponse) {
    const page = {alerts: [], options: null};
    page.buttons = {id: 'wpsc_paypal_button_1', isConnected: true, style: {display: 'block'}};
    page.spinner = {style: {display: 'none'}};
    const context = {
        document: {
            readyState: 'complete',
            getElementById: id => (id === page.buttons.id ? page.buttons : null),
            querySelectorAll: () => [],
            addEventListener() {}, removeEventListener() {}, dispatchEvent() {}
        },
        console: {log() {}, error() {}},
        URL,
        location: {href: ''},
        wpscCartReady: true,
        wpsc_validateTnc: () => true,
        wpsc_validateShippingRegion: () => true,
        wpsc_validateTaxRegion: () => true,
        wpsc_getClosestElement: () => page.spinner,
        fetch: async () => ({json: async () => serverResponse}),
        alert(message) { page.alerts.push(message); },
        wpsc_paypal: {Buttons(options) {
            page.options = options;
            return {render: () => new Promise(() => {})};
        }}
    };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(source, context);
    page.context = context;
    assert.ok(page.options, 'The PayPal button is rendered');
    return page;
}
const actions = {restart() { throw new Error('Not a declined card'); }};
(async () => {
    // The capture is refused (the order of this cart was already placed): the buyer sees why, and the buttons come back.
    const placed = 'This order was already placed, so no payment was taken. Please reload the page.';
    let page = checkout({success: false, err_msg: placed});
    await page.options.onApprove({orderID: 'ORDER-1'}, actions);
    assert.deepEqual(page.alerts, [placed]);
    assert.equal(page.buttons.style.display, 'block');
    assert.equal(page.spinner.style.display, 'none');
    assert.equal(page.context.location.href, '');

    // A validation error (sent as error_detail) is shown too: before, the script only read error_msg and the buyer saw nothing.
    const validation = 'Validation Error! The payment amount does not match.';
    page = checkout({success: false, error_detail: validation});
    await page.options.onApprove({orderID: 'ORDER-1'}, actions);
    assert.deepEqual(page.alerts, [validation]);

    // A pending capture: the buyer goes to the Thank You page of the cart, which says the payment confirmation is awaited.
    page = checkout({success: true, pending: true, order_id: 'ORDER-1', capture_id: 'CAPTURE-1'});
    await page.options.onApprove({orderID: 'ORDER-1'}, actions);
    assert.deepEqual(page.alerts, []);
    const thankYou = new URL(String(page.context.location.href));
    assert.equal(thankYou.origin + thankYou.pathname, 'https://shop.example/thank-you/');
    assert.equal(thankYou.searchParams.get('cart_id'), 'cart-1');
    assert.equal(thankYou.searchParams.get('_wpnonce'), 'nonce-wpsc_thank_you_nonce_action');

    // createOrder: the server's message is shown (before, the alert showed "{}").
    const nonce = 'Nonce check failed. The page was most likely cached. Please reload the page and try again.';
    page = checkout({success: false, err_msg: nonce});
    assert.equal(await page.options.createOrder(), undefined);
    assert.equal(page.alerts.length, 1);
    assert.ok(page.alerts[0].endsWith(nonce), page.alerts[0]);
    console.log('PayPal checkout messages: refused capture, validation error, pending capture and create order checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });

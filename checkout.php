<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout — PonnoStack Store</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2 font-bold text-slate-900">
                <span class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-sm">PS</span>
                <span>PonnoStack Store</span>
            </a>
            <div class="flex gap-3 text-xs font-semibold">
                <a href="index.php" class="text-slate-600 hover:text-indigo-600">&larr; Continue Shopping</a>
                <a href="admin.php" class="text-indigo-600 hover:underline">Admin Orders</a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 py-8">
        <div id="order-success" class="hidden bg-white border border-emerald-200 rounded-2xl p-8 text-center space-y-4 shadow-sm">
            <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-700 mx-auto flex items-center justify-center text-xl font-bold">&#10003;</div>
            <h1 class="text-2xl font-bold text-slate-900">Order Confirmed!</h1>
            <p class="text-sm text-slate-600">
                Your Cash on Delivery order has been received. Order Code:
                <strong id="success-code" class="text-indigo-700 font-mono"></strong>
            </p>
            <p id="success-total" class="text-sm font-semibold text-slate-800"></p>
            <div class="flex justify-center gap-3 pt-2">
                <a href="index.php" class="bg-indigo-600 text-white px-5 py-2.5 rounded-lg text-xs font-semibold">Back to Shop</a>
                <a href="admin.php?tab=orders" class="border border-slate-300 text-slate-700 px-5 py-2.5 rounded-lg text-xs font-semibold">Manage in Admin Panel</a>
            </div>
        </div>

        <div id="checkout-grid" class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <!-- Shipping Form -->
            <form id="checkout-form" class="lg:col-span-3 bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-4">
                <h1 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3">Cash on Delivery Checkout</h1>

                <div id="form-error" class="hidden text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3"></div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                    <input type="text" id="customer_name" required placeholder="e.g. Md. Rafiqul Islam"
                           class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Mobile Number (Bangladesh) *</label>
                    <input type="tel" id="customer_phone" required placeholder="017XXXXXXXX"
                           class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Full Delivery Address *</label>
                    <textarea id="customer_address" required rows="3" placeholder="House, Road, Area, Thana, District"
                              class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Delivery Area *</label>
                    <select id="delivery_area" onchange="renderCart()" class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm bg-white">
                        <option value="inside_dhaka">Inside Dhaka City — ৳70</option>
                        <option value="outside_dhaka">Outside Dhaka — ৳130</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Order Notes (Optional)</label>
                    <input type="text" id="notes" placeholder="Preferred size / color / delivery instruction"
                           class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm">
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs text-slate-600">
                    <strong>Payment Method:</strong> Cash on Delivery (COD) — Pay after receiving your parcel.
                </div>

                <button id="submit-btn" type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white py-3 rounded-xl text-sm font-bold cursor-pointer transition">
                    Confirm Order
                </button>
            </form>

            <!-- Cart Summary -->
            <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">Order Summary</h2>
                    <div id="cart-items" class="space-y-3"></div>
                </div>

                <div class="border-t border-slate-200 pt-4 space-y-2 text-sm">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal</span>
                        <strong id="summary-subtotal">৳0</strong>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span>Delivery Charge</span>
                        <strong id="summary-delivery">৳70</strong>
                    </div>
                    <div class="flex justify-between text-base font-bold text-slate-900 border-t border-slate-100 pt-2">
                        <span>Total Payable</span>
                        <span id="summary-total" class="text-indigo-700">৳0</span>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const CART_KEY = 'ponnostack_cart_v1';

        function getCart() {
            try { return JSON.parse(localStorage.getItem(CART_KEY) || '[]'); } catch { return []; }
        }
        function saveCart(cart) {
            localStorage.setItem(CART_KEY, JSON.stringify(cart));
            renderCart();
        }
        function changeQty(idx, delta) {
            const cart = getCart();
            if (!cart[idx]) return;
            cart[idx].qty = (cart[idx].qty || 1) + delta;
            if (cart[idx].qty <= 0) cart.splice(idx, 1);
            saveCart(cart);
        }

        function renderCart() {
            const cart = getCart();
            const box = document.getElementById('cart-items');
            const delivery = document.getElementById('delivery_area').value === 'outside_dhaka' ? 130 : 70;

            if (!cart.length) {
                box.innerHTML = '<div class="text-xs text-slate-500 py-6 text-center">Your cart is empty. <a href="index.php" class="text-indigo-600 font-semibold underline">Add products</a></div>';
                document.getElementById('summary-subtotal').textContent = '৳0';
                document.getElementById('summary-delivery').textContent = '৳' + delivery;
                document.getElementById('summary-total').textContent = '৳0';
                document.getElementById('submit-btn').disabled = true;
                return;
            }

            document.getElementById('submit-btn').disabled = false;
            let subtotal = 0;

            box.innerHTML = cart.map((item, idx) => {
                const line = item.retail_price * (item.qty || 1);
                subtotal += line;
                return `
                    <div class="flex items-center gap-3 border-b border-slate-100 pb-3">
                        ${item.image ? `<img src="${item.image}" class="w-14 h-14 object-cover rounded-lg border border-slate-200">` : '<div class="w-14 h-14 rounded-lg bg-slate-100"></div>'}
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-semibold text-slate-900 truncate">${item.name}</div>
                            ${item.variant_label ? `<div class="text-[11px] text-slate-500">${item.variant_label}</div>` : ''}
                            <div class="text-xs font-bold text-indigo-700 mt-0.5">৳${Math.round(item.retail_price)} × ${item.qty} = ৳${Math.round(line)}</div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="changeQty(${idx}, -1)" class="w-6 h-6 rounded border border-slate-300 text-xs font-bold cursor-pointer">-</button>
                            <span class="w-5 text-center text-xs font-semibold">${item.qty}</span>
                            <button type="button" onclick="changeQty(${idx}, 1)" class="w-6 h-6 rounded border border-slate-300 text-xs font-bold cursor-pointer">+</button>
                        </div>
                    </div>
                `;
            }).join('');

            document.getElementById('summary-subtotal').textContent = '৳' + Math.round(subtotal).toLocaleString();
            document.getElementById('summary-delivery').textContent = '৳' + delivery;
            document.getElementById('summary-total').textContent = '৳' + Math.round(subtotal + delivery).toLocaleString();
        }

        document.getElementById('checkout-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('form-error');
            errBox.classList.add('hidden');
            const cart = getCart();
            if (!cart.length) return;

            const btn = document.getElementById('submit-btn');
            btn.disabled = true;
            btn.textContent = 'Placing Order...';

            try {
                const res = await fetch('api/order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'create',
                        customer_name: document.getElementById('customer_name').value.trim(),
                        customer_phone: document.getElementById('customer_phone').value.trim(),
                        customer_address: document.getElementById('customer_address').value.trim(),
                        delivery_area: document.getElementById('delivery_area').value,
                        notes: document.getElementById('notes').value.trim(),
                        items: cart.map(i => ({
                            unified_id: i.unified_id,
                            qty: i.qty,
                            variant_label: i.variant_label || ''
                        }))
                    })
                });
                const data = await res.json();
                if (!data.ok) {
                    errBox.textContent = data.error || 'Failed to place order';
                    errBox.classList.remove('hidden');
                    return;
                }

                localStorage.removeItem(CART_KEY);
                document.getElementById('checkout-grid').classList.add('hidden');
                document.getElementById('order-success').classList.remove('hidden');
                document.getElementById('success-code').textContent = data.order_code;
                document.getElementById('success-total').textContent = 'Total Payable on Delivery: ৳' + Math.round(data.total_amount).toLocaleString();
            } catch (err) {
                errBox.textContent = 'Network error: ' + err.message;
                errBox.classList.remove('hidden');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Confirm Order';
            }
        });

        renderCart();
    </script>
</body>
</html>

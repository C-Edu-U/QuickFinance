<?php

/*
 * Default categories created for every new user on first login.
 * Names are kept exactly as in the owner's original phone app (Portuguese and
 * Spanish); groups are English. Each row: [name, icon, colour, group].
 * Users can rename, recolour, archive or add categories afterwards.
 */

return [
    'expense' => [
        ['Pérdida cripto', 'bi-graph-down-arrow', '#8b5cf6', 'Finance'],
        ['Gasolina', 'bi-fuel-pump-fill', '#f43f5e', 'Transport'],
        ['Crédito', 'bi-credit-card-2-back', '#f59e0b', 'Finance'],
        ['Pago servicios', 'bi-receipt-cutoff', '#3a62f0', 'Home'],
        ['Gastos del shop', 'bi-shop', '#06b6d4', 'Business'],
        ['Trámites', 'bi-file-earmark-text', '#8b5cf6', 'Other'],
        ['Comisiones', 'bi-percent', '#f59e0b', 'Finance'],
        ['Tarjeta de créd.', 'bi-credit-card', '#fb7185', 'Finance'],
        ['Banco', 'bi-bank2', '#f59e0b', 'Finance'],
        ['Préstamo', 'bi-cash-stack', '#10b981', 'Finance'],
        ['Transferencia', 'bi-arrow-left-right', '#06b6d4', 'Finance'],
        ['Comida e bebida', 'bi-cup-straw', '#10b981', 'Food'],
        ['Roupas', 'bi-bag-heart', '#2dd4a7', 'Shopping'],
        ['Frutas', 'bi-apple', '#f43f5e', 'Food'],
        ['Fazer compra', 'bi-cart3', '#10b981', 'Food'],
        ['Transporte', 'bi-bus-front', '#10b981', 'Transport'],
        ['Habitação', 'bi-house-door-fill', '#f59e0b', 'Home'],
        ['Viagem', 'bi-airplane-fill', '#3a62f0', 'Travel'],
        ['Bebidas', 'bi-cup-hot-fill', '#8b5cf6', 'Food'],
        ['Conta de serviço púb.', 'bi-droplet-fill', '#06b6d4', 'Home'],
        ['Presente', 'bi-gift-fill', '#f43f5e', 'Other'],
        ['Educação', 'bi-mortarboard-fill', '#f59e0b', 'Personal'],
        ['Legumes', 'bi-flower1', '#10b981', 'Food'],
        ['Lanches', 'bi-egg-fried', '#f43f5e', 'Food'],
        ['Conta de telefone', 'bi-phone-fill', '#10b981', 'Home'],
        ['Infantil', 'bi-balloon-fill', '#8b5cf6', 'Family'],
        ['Desporto', 'bi-bicycle', '#06b6d4', 'Personal'],
        ['Imposto', 'bi-file-earmark-ruled', '#f43f5e', 'Finance'],
        ['Digital', 'bi-display', '#3a62f0', 'Subscriptions'],
        ['Saúde', 'bi-heart-pulse-fill', '#f43f5e', 'Health'],
        ['Entretenimento', 'bi-controller', '#8b5cf6', 'Leisure'],
        ['Automóvel', 'bi-car-front-fill', '#8b5cf6', 'Transport'],
        ['Social', 'bi-people-fill', '#f59e0b', 'Leisure'],
        ['Seguro', 'bi-shield-check', '#8b5cf6', 'Finance'],
        ['Escritório', 'bi-pencil-fill', '#3a62f0', 'Business'],
        ['Livro', 'bi-book-fill', '#3a62f0', 'Personal'],
        ['Cigarro', 'bi-fire', '#f43f5e', 'Personal'],
        ['Animal de estimação', 'bi-heart-fill', '#fb7185', 'Family'],
        ['Beleza', 'bi-scissors', '#f43f5e', 'Personal'],
        ['Hamburger', 'bi-basket2-fill', '#f59e0b', 'Food'],
    ],
    'income' => [
        ['Ganancia BTC', 'bi-currency-bitcoin', '#8b5cf6', 'Investment'],
        ['Devol. préstamo', 'bi-arrow-return-left', '#f59e0b', 'Finance'],
        ['Préstamo', 'bi-credit-card-2-front', '#f59e0b', 'Finance'],
        ['Crédito', 'bi-calculator-fill', '#3a62f0', 'Finance'],
        ['Renda', 'bi-house-check-fill', '#06b6d4', 'Passive income'],
        ['Donação', 'bi-box2-heart-fill', '#10b981', 'Other'],
        ['Dividendos', 'bi-graph-up-arrow', '#10b981', 'Investment'],
        ['Restituição', 'bi-arrow-counterclockwise', '#8b5cf6', 'Finance'],
        ['Salário', 'bi-wallet-fill', '#f43f5e', 'Work'],
        ['Venda', 'bi-tag-fill', '#3a62f0', 'Business'],
        ['Prêmio', 'bi-trophy-fill', '#f59e0b', 'Other'],
        ['Cupão', 'bi-ticket-perforated-fill', '#f43f5e', 'Other'],
        ['Outro', 'bi-grid-fill', '#fb7185', 'Other'],
    ],
];

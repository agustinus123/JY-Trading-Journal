<?php
header('X-LiteSpeed-Cache-Control: no-cache');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?>
<!DOCTYPE html>
<html lang="id" class="antialiased">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JY Trading Journal</title>
    
    <!-- Google Fonts: Inter & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Compiled Tailwind CSS & Alpine.js -->
    <link rel="stylesheet" href="assets/css/app.css?v=4">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #f8fafc; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen" x-data="tradingJournal()" x-init="init()">

    <!-- Top Navigation Bar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <!-- Brand Title Only -->
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center text-white font-bold shadow-sm shadow-indigo-200">
                    JY
                </div>
                <div class="flex items-center gap-2.5">
                    <h1 class="font-bold text-slate-900 text-lg sm:text-xl tracking-tight">JY Trading Journal</h1>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border"
                          :class="streamConnected ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200'">
                        <span class="w-1.5 h-1.5 rounded-full animate-pulse" :class="streamConnected ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                        <span x-text="streamConnected ? 'Real-Time MT5' : (account ? 'Disconnected' : 'Connecting...')"></span>
                    </span>
                </div>
            </div>

            <!-- Right Controls: Cent/USD Toggle & Refresh -->
            <div class="flex items-center gap-2 sm:gap-3" x-show="account" x-cloak>
                <!-- Trading Account Selector -->
                <select x-show="accounts.length > 1" x-cloak x-model="selectedAccountNumber" @change="switchAccount()"
                        aria-label="Pilih akun trading"
                        class="max-w-[170px] sm:max-w-[220px] min-w-0 px-2.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <template x-for="item in accounts" :key="item.account_number">
                        <option :value="String(item.account_number)" x-text="(item.account_name || 'Akun') + ' (#' + item.account_number + ')'"></option>
                    </template>
                </select>

                <!-- Toggle USC vs USD -->
                <div class="bg-slate-100 p-1 rounded-lg flex items-center border border-slate-200 text-xs font-semibold">
                    <button 
                        @click="showInUsd = false; drawChart()" 
                        :class="!showInUsd ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                        class="px-2.5 py-1 rounded-md transition">
                        CENT (<span x-text="account?.currency || 'USC'"></span>)
                    </button>
                    <button 
                        @click="showInUsd = true; drawChart()" 
                        :class="showInUsd ? 'bg-white text-indigo-600 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                        class="px-2.5 py-1 rounded-md transition">
                        USD ($)
                    </button>
                </div>

                <!-- Live Clock & Manual Sync Button -->
                <button @click="fetchData()" :title="'Sinkron Manual' + (account?.last_updated ? ' • Sync terakhir: ' + account.last_updated : '')" class="p-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 transition flex items-center gap-1.5 text-xs">
                    <svg :class="loading ? 'animate-spin text-indigo-600' : ''" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span class="hidden md:inline font-mono text-[11px] text-slate-500" x-text="currentTime"></span>
                </button>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

        <!-- Empty State -->
        <div x-show="!loading && !account" x-cloak class="bg-white rounded-2xl border border-slate-200 p-12 text-center max-w-lg mx-auto my-12">
            <div class="w-12 h-12 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center mx-auto mb-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h2 class="text-lg font-bold text-slate-900">Menunggu Data dari MT5</h2>
            <p class="text-sm text-slate-500 mt-1">Pastikan EA <strong>JY_Journal_Sync</strong> sudah terpasang di chart MT5 dan URL <code class="bg-slate-100 px-1.5 py-0.5 rounded text-slate-700">http://jy-trading-journal.local</code> sudah diizinkan.</p>
        </div>

        <!-- Dashboard Content -->
        <template x-if="account">
            <div class="space-y-6">

                <!-- Account Information -->
                <section class="bg-white rounded-xl border border-slate-200/80 shadow-sm px-4 py-3 sm:px-5">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-x-5 gap-y-3">
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Nama Akun</p>
                            <p class="mt-1 text-sm font-semibold text-slate-800 whitespace-normal break-words" :title="account.account_name || '-'" x-text="account.account_name || '-'"></p>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Nomor Akun</p>
                            <p class="mt-1 text-sm font-semibold font-mono text-slate-800 truncate" x-text="account.account_number || '-'"></p>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Broker</p>
                            <p class="mt-1 text-sm font-semibold text-slate-800 truncate" :title="account.broker || '-'" x-text="account.broker || '-'"></p>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Server</p>
                            <p class="mt-1 text-sm font-semibold text-slate-800 truncate" :title="account.server || '-'" x-text="account.server || '-'"></p>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Leverage</p>
                            <p class="mt-1 text-sm font-semibold font-mono text-slate-800" x-text="'1:' + (account.leverage || '-')"></p>
                        </div>
                    </div>
                </section>

                <!-- Top KPI Cards (7 Cards) -->
                <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                    <!-- Growth -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Growth</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight mt-1.5 truncate"
                               :class="stats.total_growth >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                               x-text="(stats.total_growth >= 0 ? '+' : '') + stats.total_growth.toFixed(2) + '%'"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Net Dep</span>
                            <span class="font-mono text-slate-600 truncate" :title="formatMoney(stats.initial_deposit)" x-text="formatMoney(stats.initial_deposit)"></span>
                        </div>
                    </div>

                    <!-- Net Profit -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Net Profit</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight mt-1.5 truncate"
                               :class="stats.net_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                               :title="formatSignedMoney(stats.net_profit)"
                               x-text="formatSignedMoney(stats.net_profit)"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Pips</span>
                            <span class="font-mono text-slate-600 truncate" x-text="(Number(stats.total_pips) >= 0 ? '+' : '') + Number(stats.total_pips || 0).toFixed(1)"></span>
                        </div>
                    </div>

                    <!-- Balance -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Balance</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight text-slate-900 mt-1.5 truncate"
                               :title="formatMoney(account.balance)"
                               x-text="formatMoney(account.balance)"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Margin</span>
                            <span class="font-mono text-slate-600 truncate" :title="formatMoney(account.margin)" x-text="formatMoney(account.margin)"></span>
                        </div>
                    </div>

                    <!-- Equity -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Equity</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight text-slate-900 mt-1.5 truncate"
                               :title="formatMoney(account.equity)"
                               x-text="formatMoney(account.equity)"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Float</span>
                            <span class="font-mono font-medium truncate"
                                  :class="stats.floating_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                  :title="formatSignedMoney(stats.floating_profit)"
                                  x-text="formatSignedMoney(stats.floating_profit)"></span>
                        </div>
                    </div>

                    <!-- Deposits & Withdrawals -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Deposits</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight text-slate-900 mt-1.5 truncate"
                               :title="formatMoney(stats.total_deposit)"
                               x-text="formatMoney(stats.total_deposit)"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">WD</span>
                            <span class="font-mono text-rose-500 truncate" :title="formatMoney(stats.total_withdrawal)" x-text="formatMoney(stats.total_withdrawal)"></span>
                        </div>
                    </div>

                    <!-- Win Rate & Trades -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Win Rate</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight text-indigo-600 mt-1.5 truncate"
                               x-text="stats.win_rate.toFixed(1) + '%'"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Trades</span>
                            <span class="font-mono text-slate-600 truncate"><span x-text="stats.win_trades"></span>W / <span x-text="stats.loss_trades"></span>L</span>
                        </div>
                    </div>

                    <!-- Max Drawdown & Profit Factor -->
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col justify-between min-w-0 hover:border-slate-300/80 transition col-span-2 sm:col-span-1">
                        <div>
                            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider truncate">Max Drawdown</p>
                            <p class="text-[15px] sm:text-base font-bold font-mono tracking-tight text-rose-600 mt-1.5 truncate"
                               x-text="stats.max_dd_rel.toFixed(2) + '%'"></p>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-1.5 min-w-0">
                            <span class="shrink-0">Profit Factor</span>
                            <span class="font-mono font-semibold text-slate-700 truncate" x-text="stats.profit_factor"></span>
                        </div>
                    </div>
                </div>

                <!-- Interactive Chart Section -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Performance Curve</h2>
                            <p class="text-xs text-slate-500" x-show="hoverPoint" x-cloak>
                                Trade #<span class="font-mono font-semibold" x-text="hoverPoint?.index"></span> (<span x-text="hoverPoint?.date"></span>) • 
                                <span class="font-semibold" x-text="hoverPoint?.symbol"></span>: 
                                <span class="font-mono font-bold" :class="hoverPoint?.profit >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="(hoverPoint?.profit >= 0 ? '+' : '') + formatMoney(hoverPoint?.profit || 0)"></span>
                            </p>
                            <p class="text-xs text-slate-400" x-show="!hoverPoint">Arahkan kursor ke grafik untuk melihat detail tiap transaksi</p>
                        </div>

                        <!-- Chart Mode Switcher -->
                        <div class="bg-slate-100 p-1 rounded-lg flex items-center text-xs font-medium">
                            <button @click="chartMode = 'growth'; drawChart()" :class="chartMode === 'growth' ? 'bg-white text-indigo-600 shadow-sm' : 'text-slate-600'" class="px-3 py-1 rounded-md transition">Growth (%)</button>
                            <button @click="chartMode = 'balance'; drawChart()" :class="chartMode === 'balance' ? 'bg-white text-indigo-600 shadow-sm' : 'text-slate-600'" class="px-3 py-1 rounded-md transition">Balance</button>
                        </div>
                    </div>

                    <div class="relative w-full h-64 sm:h-72">
                        <canvas id="jyChart" @mousemove="handleChartHover($event)" @mouseleave="hoverPoint = null; drawChart()" class="w-full h-full cursor-crosshair"></canvas>
                    </div>
                </div>

                <!-- Daily Profit Calendar Section -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-5">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Kalender Profit Harian</h2>
                            <p class="text-xs text-slate-400">Klik tanggal untuk melihat rincian transaksi pada hari tersebut</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <!-- Monthly Summary Pills -->
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <div class="px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center gap-1.5">
                                    <span class="text-slate-500">Profit Bulan:</span>
                                    <span class="font-mono font-bold"
                                          :class="calendarMonthStats.profit >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                          x-text="formatSignedMoney(calendarMonthStats.profit)"></span>
                                </div>
                                <div class="px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center gap-1.5">
                                    <span class="text-slate-500">Hari Aktif:</span>
                                    <span class="font-mono font-semibold text-slate-800" x-text="calendarMonthStats.tradingDays"></span>
                                    <span class="text-[11px] font-mono">
                                        (<span class="text-emerald-600" x-text="calendarMonthStats.winDays + 'W'"></span> /
                                        <span class="text-rose-600" x-text="calendarMonthStats.lossDays + 'L'"></span>)
                                    </span>
                                </div>
                                <div class="px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center gap-1.5">
                                    <span class="text-slate-500">Trades:</span>
                                    <span class="font-mono font-semibold text-slate-800" x-text="calendarMonthStats.trades"></span>
                                </div>
                            </div>

                            <!-- Month Navigation -->
                            <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl border border-slate-200">
                                <button @click="prevMonth()" title="Bulan Sebelumnya" class="p-1.5 rounded-lg hover:bg-white text-slate-600 hover:text-slate-900 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                </button>
                                <div class="flex items-center gap-1">
                                    <select :value="calendarMonth" @change="setCalendarMonth($event.target.value)" aria-label="Pilih bulan kalender"
                                            class="max-w-[122px] bg-transparent px-1.5 py-1 text-xs sm:text-sm font-semibold text-slate-800 capitalize focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded-lg">
                                        <template x-for="(monthName, monthIndex) in calendarMonthNames" :key="monthIndex">
                                            <option :value="monthIndex" x-text="monthName"></option>
                                        </template>
                                    </select>
                                    <select :value="calendarYear" @change="setCalendarYear($event.target.value)" aria-label="Pilih tahun kalender"
                                            class="bg-transparent px-1.5 py-1 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded-lg">
                                        <template x-for="year in calendarYears" :key="year">
                                            <option :value="year" x-text="year"></option>
                                        </template>
                                    </select>
                                </div>
                                <button @click="nextMonth()" title="Bulan Berikutnya" class="p-1.5 rounded-lg hover:bg-white text-slate-600 hover:text-slate-900 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                </button>
                                <button @click="goToLatestMonth()" class="ml-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-white text-indigo-600 shadow-sm hover:bg-indigo-50 transition">
                                    Terbaru
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Weekday Headers -->
                    <div class="grid grid-cols-7 gap-1.5 sm:gap-2 mb-1.5 sm:mb-2">
                        <template x-for="dayName in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="dayName">
                            <div class="text-center text-[11px] font-semibold text-slate-400 uppercase tracking-wider py-1" x-text="dayName"></div>
                        </template>
                    </div>

                    <!-- Calendar Days Grid -->
                    <div class="grid grid-cols-7 gap-1.5 sm:gap-2">
                        <template x-for="cell in calendarDays" :key="cell.key">
                            <div class="min-h-[68px] sm:min-h-[86px]">
                                <template x-if="cell.empty">
                                    <div class="h-full rounded-xl bg-slate-50/40 border border-dashed border-slate-100"></div>
                                </template>
                                <template x-if="!cell.empty">
                                    <button type="button"
                                            @click="selectCalendarDay(cell.dateStr)"
                                            class="w-full h-full rounded-xl border p-1.5 sm:p-2.5 flex flex-col justify-between text-left transition relative"
                                            :class="[
                                                selectedCalendarDate === cell.dateStr ? 'ring-2 ring-indigo-600 border-indigo-400' : '',
                                                cell.isToday && selectedCalendarDate !== cell.dateStr ? 'ring-2 ring-indigo-400/50' : '',
                                                cell.data
                                                    ? (cell.data.profit > 0
                                                        ? 'bg-emerald-50/80 border-emerald-200 hover:bg-emerald-100/70'
                                                        : (cell.data.profit < 0
                                                            ? 'bg-rose-50/80 border-rose-200 hover:bg-rose-100/70'
                                                            : 'bg-slate-100 border-slate-300 hover:bg-slate-200/70'))
                                                    : 'bg-white border-slate-200/70 hover:bg-slate-50'
                                            ]">
                                        <div class="w-full flex items-center justify-between gap-1">
                                            <span class="text-xs font-mono font-semibold"
                                                  :class="cell.isToday ? 'text-indigo-600 font-bold' : (cell.data ? 'text-slate-700' : 'text-slate-400')"
                                                  x-text="cell.day"></span>
                                            <span x-show="cell.data"
                                                  class="hidden sm:inline-flex px-1.5 py-0.5 rounded text-[10px] font-mono font-medium"
                                                  :class="cell.data?.profit >= 0 ? 'bg-emerald-100/80 text-emerald-700' : 'bg-rose-100/80 text-rose-700'"
                                                  x-text="cell.data ? (cell.data.trades + 't') : ''"></span>
                                        </div>

                                        <div x-show="cell.data" class="w-full mt-1">
                                            <p class="font-mono font-bold text-[10px] sm:text-xs truncate"
                                               :class="cell.data?.profit > 0 ? 'text-emerald-700' : (cell.data?.profit < 0 ? 'text-rose-700' : 'text-slate-700')"
                                               x-text="cell.data ? formatCellMoney(cell.data.profit) : ''"></p>
                                            <p class="text-[9px] sm:text-[10px] font-mono text-slate-500 truncate hidden sm:block"
                                               x-text="cell.data ? ((cell.data.pips >= 0 ? '+' : '') + cell.data.pips.toFixed(1) + ' pips') : ''"></p>
                                            <p class="text-[9px] font-mono text-slate-500 sm:hidden"
                                               x-text="cell.data ? (cell.data.trades + 'x') : ''"></p>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- Selected Day Detail Drawer -->
                    <div x-show="selectedCalendarDate" x-cloak class="mt-5 pt-5 border-t border-slate-200">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                            <div>
                                <h3 class="text-sm font-bold text-slate-900 capitalize" x-text="formatFullDate(selectedCalendarDate)"></h3>
                                <p class="text-xs text-slate-500" x-show="selectedDayData">
                                    <span class="font-mono font-semibold" x-text="selectedDayData?.trades || 0"></span> transaksi •
                                    Win Rate: <span class="font-mono font-semibold" x-text="selectedDayData && selectedDayData.trades ? ((selectedDayData.wins / selectedDayData.trades) * 100).toFixed(1) + '%' : '0%'"></span> •
                                    Pips: <span class="font-mono font-semibold" :class="(selectedDayData?.pips || 0) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="selectedDayData ? ((selectedDayData.pips >= 0 ? '+' : '') + selectedDayData.pips.toFixed(1)) : '0.0'"></span>
                                </p>
                                <p class="text-xs text-slate-400" x-show="!selectedDayData">Tidak ada transaksi yang ditutup pada tanggal ini.</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span x-show="selectedDayData"
                                      class="text-sm sm:text-base font-mono font-bold px-3 py-1 rounded-lg border"
                                      :class="(selectedDayData?.profit || 0) >= 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                      x-text="selectedDayData ? formatSignedMoney(selectedDayData.profit) : ''"></span>
                                <button @click="selectedCalendarDate = null" class="px-2.5 py-1 text-xs font-medium text-slate-500 hover:text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                                    Tutup
                                </button>
                            </div>
                        </div>

                        <div x-show="selectedDayData && selectedDayData.items.length > 0" class="overflow-x-auto rounded-xl border border-slate-200">
                            <table class="w-full text-left border-collapse text-xs sm:text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase">
                                        <th class="py-2.5 px-3">Close Time</th>
                                        <th class="py-2.5 px-3">Symbol</th>
                                        <th class="py-2.5 px-3">Type</th>
                                        <th class="py-2.5 px-3 text-right">Volume</th>
                                        <th class="py-2.5 px-3 text-right">Pips</th>
                                        <th class="py-2.5 px-3 text-right">Net Profit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-mono text-xs">
                                    <template x-for="tr in (selectedDayData?.items || [])" :key="tr.ticket">
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="py-2 px-3 text-slate-500 whitespace-nowrap" x-text="(tr.close_time || '').slice(11, 19) || tr.close_time"></td>
                                            <td class="py-2 px-3 font-sans font-bold text-slate-900" x-text="tr.symbol"></td>
                                            <td class="py-2 px-3">
                                                <span :class="tr.type === 'BUY' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-rose-50 text-rose-700 border-rose-200'" class="px-2 py-0.5 rounded text-[11px] font-sans font-bold border" x-text="tr.type"></span>
                                            </td>
                                            <td class="py-2 px-3 text-right" x-text="Number(tr.volume).toFixed(2)"></td>
                                            <td class="py-2 px-3 text-right" :class="Number(tr.pips) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="(Number(tr.pips) >= 0 ? '+' : '') + Number(tr.pips).toFixed(1)"></td>
                                            <td class="py-2 px-3 text-right font-bold" :class="netTradeProfit(tr) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="formatSignedMoney(netTradeProfit(tr))"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Monthly Recap Table (Myfxbook / MQL5 Style) -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Rekap Bulanan</h2>
                            <p class="text-xs text-slate-400">
                                Ringkasan performa per bulan sejak <span class="font-medium text-slate-600 capitalize" x-text="accountStartLabel"></span>
                            </p>
                        </div>

                        <!-- Mode Switcher: Growth (%) vs Nominal Profit -->
                        <div class="bg-slate-100 p-1 rounded-lg flex items-center text-xs font-medium border border-slate-200">
                            <button @click="monthlyRecapMode = 'pct'"
                                    :class="monthlyRecapMode === 'pct' ? 'bg-white text-indigo-600 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                    class="px-3 py-1 rounded-md transition">
                                Growth (%)
                            </button>
                            <button @click="monthlyRecapMode = 'profit'"
                                    :class="monthlyRecapMode === 'profit' ? 'bg-white text-indigo-600 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                    class="px-3 py-1 rounded-md transition">
                                Profit
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200/80">
                        <table class="w-full text-right border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-semibold text-slate-500">
                                    <th class="py-2.5 px-3 text-left sticky left-0 bg-slate-50/95">Tahun</th>
                                    <template x-for="mLabel in ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']" :key="mLabel">
                                        <th class="py-2.5 px-2.5 min-w-[60px] font-semibold" x-text="mLabel"></th>
                                    </template>
                                    <th class="py-2.5 px-3 min-w-[76px] border-l border-slate-200 bg-slate-100/70 text-slate-700">Year</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono">
                                <template x-for="row in monthlyRecapRows" :key="row.year">
                                    <tr class="hover:bg-slate-50/60 transition">
                                        <td class="py-2.5 px-3 text-left font-sans font-bold text-slate-800 sticky left-0 bg-white" x-text="row.year"></td>
                                        <template x-for="cell in row.months" :key="cell.key">
                                            <td class="py-2.5 px-2.5 whitespace-nowrap">
                                                <template x-if="cell.active">
                                                    <button type="button"
                                                            @click="jumpToCalendarMonth(row.year, cell.month)"
                                                            :title="cell.trades + ' trades • ' + formatSignedMoney(cell.profit) + ' (' + (cell.pct >= 0 ? '+' : '') + cell.pct.toFixed(2) + '%)'"
                                                            class="hover:underline focus:outline-none font-medium"
                                                            :class="cell.trades === 0
                                                                ? 'text-slate-400'
                                                                : ((monthlyRecapMode === 'pct' ? cell.pct : cell.profit) > 0
                                                                    ? 'text-emerald-600'
                                                                    : ((monthlyRecapMode === 'pct' ? cell.pct : cell.profit) < 0
                                                                        ? 'text-rose-600'
                                                                        : 'text-slate-500'))"
                                                            x-text="monthlyRecapMode === 'pct'
                                                                ? (cell.pct.toFixed(2))
                                                                : formatCellMoney(cell.profit)">
                                                    </button>
                                                </template>
                                            </td>
                                        </template>
                                        <td class="py-2.5 px-3 font-bold whitespace-nowrap border-l border-slate-200 bg-slate-50/50"
                                            :class="row.trades === 0
                                                ? 'text-slate-400'
                                                : ((monthlyRecapMode === 'pct' ? row.yearPct : row.yearProfit) > 0
                                                    ? 'text-emerald-600'
                                                    : ((monthlyRecapMode === 'pct' ? row.yearPct : row.yearProfit) < 0
                                                        ? 'text-rose-600'
                                                        : 'text-slate-600'))"
                                            x-text="monthlyRecapMode === 'pct'
                                                ? (row.yearPct.toFixed(2) + '%')
                                                : formatSignedMoney(row.yearProfit)">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Navigation Tabs -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                    <div class="border-b border-slate-200 px-4 sm:px-6 flex items-center gap-6 overflow-x-auto">
                        <button @click="activeTab = 'stats'" :class="activeTab === 'stats' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition">
                            Statistics
                        </button>
                        <button @click="activeTab = 'trading'" :class="activeTab === 'trading' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition flex items-center gap-2">
                            Trading (Open)
                            <span x-show="openPositions.length > 0" class="px-2 py-0.5 text-xs rounded-full bg-indigo-100 text-indigo-700 font-mono" x-text="openPositions.length"></span>
                        </button>
                        <button @click="activeTab = 'pending'" :class="activeTab === 'pending' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition flex items-center gap-2">
                            Pending Orders
                            <span class="px-2 py-0.5 text-xs rounded-full bg-amber-100 text-amber-700 font-mono" x-text="pendingOrders.length"></span>
                        </button>
                        <button @click="activeTab = 'history'" :class="activeTab === 'history' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition flex items-center gap-2">
                            History
                            <span class="px-2 py-0.5 text-xs rounded-full bg-slate-100 text-slate-600 font-mono" x-text="history.length"></span>
                        </button>
                        <button @click="activeTab = 'symbols'" :class="activeTab === 'symbols' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition">
                            Symbols
                        </button>
                        <button @click="activeTab = 'balance'" :class="activeTab === 'balance' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'" class="py-3.5 border-b-2 font-semibold text-sm whitespace-nowrap transition flex items-center gap-2">
                            Balance Ops
                            <span class="px-2 py-0.5 text-xs rounded-full bg-slate-100 text-slate-600 font-mono" x-text="balanceOps.length"></span>
                        </button>
                    </div>

                    <!-- TAB 1: STATISTICS -->
                    <div x-show="activeTab === 'stats'" class="p-5 sm:p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-10 gap-y-2 text-sm">
                            <div class="divide-y divide-slate-100">
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Trades:</span><span class="font-mono font-semibold" x-text="stats.total_trades"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Profit Trades:</span><span class="font-mono font-semibold text-emerald-600" x-text="`${stats.win_trades} (${stats.win_rate.toFixed(2)}%)`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Loss Trades:</span><span class="font-mono font-semibold text-rose-600" x-text="`${stats.loss_trades} (${stats.loss_rate.toFixed(2)}%)`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Best Trade:</span><span class="font-mono font-semibold text-emerald-600" x-text="formatMoney(stats.best_trade)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Worst Trade:</span><span class="font-mono font-semibold text-rose-600" x-text="formatMoney(stats.worst_trade)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Gross Profit:</span><span class="font-mono font-semibold text-emerald-600" x-text="formatMoney(stats.gross_profit)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Gross Loss:</span><span class="font-mono font-semibold text-rose-600" x-text="formatMoney(stats.gross_loss)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Maximum Consecutive Wins:</span><span class="font-mono font-semibold" x-text="`${stats.max_consec_wins} (${formatMoney(stats.max_consec_wins_money)})`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Maximal Consecutive Profit:</span><span class="font-mono font-semibold text-emerald-600" x-text="`${formatMoney(stats.max_profit_streak_money)} (${stats.max_profit_streak_count})`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Average Holding Time:</span><span class="font-mono font-semibold" x-text="formatDuration(stats.avg_holding_sec)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Deposits:</span><span class="font-mono font-semibold text-emerald-600" x-text="formatMoney(stats.total_deposit)"></span></div>
                            </div>

                            <div class="divide-y divide-slate-100">
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Profit Factor:</span><span class="font-mono font-semibold" x-text="stats.profit_factor"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Expected Payoff:</span><span class="font-mono font-semibold" x-text="formatMoney(stats.expected_payoff)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Recovery Factor:</span><span class="font-mono font-semibold" x-text="stats.recovery_factor"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Sharpe Ratio:</span><span class="font-mono font-semibold" x-text="stats.sharpe_ratio"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Average Profit:</span><span class="font-mono font-semibold text-emerald-600" x-text="formatMoney(stats.avg_profit)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Average Loss:</span><span class="font-mono font-semibold text-rose-600" x-text="formatMoney(stats.avg_loss)"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Long Trades (Won):</span><span class="font-mono font-semibold" x-text="`${stats.long_trades} (${stats.long_win_rate}%)`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Short Trades (Won):</span><span class="font-mono font-semibold" x-text="`${stats.short_trades} (${stats.short_win_rate}%)`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Maximum Consecutive Losses:</span><span class="font-mono font-semibold" x-text="`${stats.max_consec_losses} (${formatMoney(stats.max_consec_losses_money)})`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Maximal Consecutive Loss:</span><span class="font-mono font-semibold text-rose-600" x-text="`${formatMoney(stats.max_loss_streak_money)} (${stats.max_loss_streak_count})`"></span></div>
                                <div class="py-2.5 flex justify-between"><span class="text-slate-500">Withdrawals:</span><span class="font-mono font-semibold text-rose-600" x-text="formatMoney(stats.total_withdrawal)"></span></div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: TRADING (OPEN POSITIONS) -->
                    <div x-show="activeTab === 'trading'" x-cloak>
                        <div x-show="openPositions.length === 0" class="p-10 text-center text-slate-400 text-sm">
                            Tidak ada posisi terbuka (floating) saat ini.
                        </div>
                        <div x-show="openPositions.length > 0" class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-50/80 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase">
                                        <th class="py-3 px-4">Symbol</th>
                                        <th class="py-3 px-4">Type</th>
                                        <th class="py-3 px-4 text-right">Volume</th>
                                        <th class="py-3 px-4">Open Time</th>
                                        <th class="py-3 px-4 text-right">Open Price</th>
                                        <th class="py-3 px-4 text-right">Current</th>
                                        <th class="py-3 px-4 text-right">SL / TP</th>
                                        <th class="py-3 px-4 text-right">Swap</th>
                                        <th class="py-3 px-4 text-right">Profit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-mono tabular-nums text-xs sm:text-sm">
                                    <template x-for="pos in openPositions" :key="pos.ticket">
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="py-3 px-4 font-sans font-bold text-slate-900" x-text="pos.symbol"></td>
                                            <td class="py-3 px-4">
                                                <span :class="pos.type === 'BUY' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-rose-50 text-rose-700 border-rose-200'" class="px-2 py-0.5 rounded text-xs font-sans font-bold border" x-text="pos.type"></span>
                                            </td>
                                            <td class="py-3 px-4 text-right" x-text="Number(pos.volume).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-slate-500 text-xs whitespace-nowrap" x-text="pos.open_time"></td>
                                            <td class="py-3 px-4 text-right whitespace-nowrap" x-text="Number(pos.open_price).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right whitespace-nowrap" x-text="Number(pos.current_price).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right text-slate-400 text-xs whitespace-nowrap" x-text="`${Number(pos.sl).toFixed(2)} / ${Number(pos.tp).toFixed(2)}`"></td>
                                            <td class="py-3 px-4 text-right text-slate-500 whitespace-nowrap" x-text="formatMoney(pos.swap)"></td>
                                            <td class="py-3 px-4 text-right font-bold whitespace-nowrap" :class="Number(pos.profit) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="formatSignedMoney(pos.profit)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="bg-slate-50/90 border-t-2 border-slate-200 font-mono tabular-nums text-xs sm:text-sm">
                                    <tr>
                                        <td colspan="2" class="py-3 px-4 font-sans font-bold text-slate-700 whitespace-nowrap">
                                            Total (<span x-text="openPositions.length"></span> posisi)
                                        </td>
                                        <td class="py-3 px-4 text-right font-bold text-slate-900" x-text="openPositionsSummary.volume.toFixed(2)"></td>
                                        <td class="py-3 px-4 text-right font-sans text-xs font-medium text-slate-400 whitespace-nowrap">Avg Price:</td>
                                        <td class="py-3 px-4 text-right font-bold text-slate-900 whitespace-nowrap" x-text="openPositionsSummary.avgPrice.toFixed(2)"></td>
                                        <td colspan="2" class="py-3 px-4"></td>
                                        <td class="py-3 px-4 text-right font-semibold text-slate-600 whitespace-nowrap" x-text="formatMoney(openPositionsSummary.swap)"></td>
                                        <td class="py-3 px-4 text-right font-bold whitespace-nowrap"
                                            :class="openPositionsSummary.profit >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                            x-text="formatSignedMoney(openPositionsSummary.profit)"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- PENDING ORDERS -->
                    <div x-show="activeTab === 'pending'" x-cloak class="border-t border-slate-200">
                        <div x-show="pendingOrders.length === 0" class="p-8 text-center text-slate-400 text-sm">
                            Tidak ada pending order saat ini.
                        </div>
                        <div x-show="pendingOrders.length > 0" class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-50/80 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase">
                                        <th class="py-3 px-4">Symbol</th><th class="py-3 px-4">Type</th>
                                        <th class="py-3 px-4 text-right">Volume</th><th class="py-3 px-4">Setup Time</th>
                                        <th class="py-3 px-4 text-right">Entry Price</th><th class="py-3 px-4 text-right">SL / TP</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-mono tabular-nums text-xs sm:text-sm">
                                    <template x-for="order in pendingOrders" :key="order.ticket">
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="py-3 px-4 font-sans font-bold text-slate-900" x-text="order.symbol"></td>
                                            <td class="py-3 px-4"><span class="px-2 py-0.5 rounded text-xs font-sans font-bold border bg-amber-50 text-amber-700 border-amber-200" x-text="order.type"></span></td>
                                            <td class="py-3 px-4 text-right" x-text="Number(order.volume).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-slate-500 text-xs whitespace-nowrap" x-text="order.setup_time"></td>
                                            <td class="py-3 px-4 text-right whitespace-nowrap" x-text="Number(order.price).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right text-slate-400 text-xs whitespace-nowrap" x-text="Number(order.sl).toFixed(2) + ' / ' + Number(order.tp).toFixed(2)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="bg-slate-50/90 border-t-2 border-slate-200 font-mono tabular-nums text-xs sm:text-sm">
                                    <tr>
                                        <td colspan="2" class="py-3 px-4 font-sans font-bold text-slate-700 whitespace-nowrap">
                                            Total (<span x-text="pendingOrders.length"></span> order)
                                        </td>
                                        <td class="py-3 px-4 text-right font-bold text-slate-900 whitespace-nowrap" x-text="pendingOrdersSummary.volume.toFixed(2) + ' lot'"></td>
                                        <td colspan="3" class="py-3 px-4"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 3: HISTORY (CLOSED TRADES) -->
                    <div x-show="activeTab === 'history'" x-cloak>
                        <div class="p-4 bg-slate-50/50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                            <input type="text" x-model="searchSymbol" placeholder="Cari simbol (misal: XAUUSD)..." class="px-3 py-1.5 text-sm bg-white border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 w-full sm:w-64">
                            <span class="text-xs text-slate-500">Menampilkan <strong x-text="filteredHistory.length"></strong> transaksi</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-50/80 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase">
                                        <th class="py-3 px-4">Close Time</th>
                                        <th class="py-3 px-4">Symbol</th>
                                        <th class="py-3 px-4">Type</th>
                                        <th class="py-3 px-4 text-right">Volume</th>
                                        <th class="py-3 px-4 text-right">Open</th>
                                        <th class="py-3 px-4 text-right">Close</th>
                                        <th class="py-3 px-4 text-right">Pips</th>
                                        <th class="py-3 px-4 text-right">Duration</th>
                                        <th class="py-3 px-4 text-right">Net Profit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-mono tabular-nums text-xs sm:text-sm">
                                    <template x-for="tr in filteredHistory.slice(0, historyLimit)" :key="tr.ticket">
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="py-3 px-4 text-slate-500 text-xs whitespace-nowrap" x-text="tr.close_time"></td>
                                            <td class="py-3 px-4 font-sans font-bold text-slate-900" x-text="tr.symbol"></td>
                                            <td class="py-3 px-4">
                                                <span :class="tr.type === 'BUY' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-rose-50 text-rose-700 border-rose-200'" class="px-2 py-0.5 rounded text-xs font-sans font-bold border" x-text="tr.type"></span>
                                            </td>
                                            <td class="py-3 px-4 text-right" x-text="Number(tr.volume).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right text-slate-600 whitespace-nowrap" x-text="Number(tr.open_price).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right text-slate-600 whitespace-nowrap" x-text="Number(tr.close_price).toFixed(2)"></td>
                                            <td class="py-3 px-4 text-right" :class="Number(tr.pips) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="(Number(tr.pips) >= 0 ? '+' : '') + Number(tr.pips).toFixed(1)"></td>
                                            <td class="py-3 px-4 text-right text-slate-400 text-xs" x-text="formatDuration(tr.duration_seconds)"></td>
                                            <td class="py-3 px-4 text-right font-bold whitespace-nowrap" :class="netTradeProfit(tr) >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="formatSignedMoney(netTradeProfit(tr))"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div x-show="filteredHistory.length > historyLimit" class="p-4 text-center border-t border-slate-100">
                            <button @click="historyLimit += 50" class="px-4 py-2 text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg transition">
                                Muat Lebih Banyak (+50)
                            </button>
                        </div>
                    </div>

                    <!-- TAB 4: SYMBOLS BREAKDOWN -->
                    <div x-show="activeTab === 'symbols'" x-cloak class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50/80 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase">
                                    <th class="py-3 px-4">Symbol</th>
                                    <th class="py-3 px-4 text-right">Trades</th>
                                    <th class="py-3 px-4 text-right">Share (%)</th>
                                    <th class="py-3 px-4 text-right">Win Rate</th>
                                    <th class="py-3 px-4 text-right">Total Lots</th>
                                    <th class="py-3 px-4 text-right">Total Pips</th>
                                    <th class="py-3 px-4 text-right">Net Profit</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono text-xs sm:text-sm">
                                <template x-for="sym in symbols" :key="sym.symbol">
                                    <tr class="hover:bg-slate-50/70 transition">
                                        <td class="py-3 px-4 font-sans font-bold text-slate-900" x-text="sym.symbol"></td>
                                        <td class="py-3 px-4 text-right" x-text="sym.trades"></td>
                                        <td class="py-3 px-4 text-right text-slate-500" x-text="((sym.trades / stats.total_trades) * 100).toFixed(1) + '%'"></td>
                                        <td class="py-3 px-4 text-right" x-text="((sym.wins / sym.trades) * 100).toFixed(1) + '%'"></td>
                                        <td class="py-3 px-4 text-right" x-text="Number(sym.lots).toFixed(2)"></td>
                                        <td class="py-3 px-4 text-right" :class="sym.pips >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="Number(sym.pips).toFixed(1)"></td>
                                        <td class="py-3 px-4 text-right font-bold" :class="sym.profit >= 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="(sym.profit >= 0 ? '+' : '') + formatMoney(sym.profit)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <!-- TAB 5: BALANCE OPS -->
                    <div x-show="activeTab === 'balance'" x-cloak class="overflow-x-auto">
                        <div x-show="balanceOps.length === 0" class="p-10 text-center text-slate-400 text-sm">
                            Belum ada riwayat deposit atau withdrawal yang tercatat.
                        </div>
                        <table x-show="balanceOps.length > 0" class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50/80 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase">
                                    <th class="py-3 px-4">Time</th>
                                    <th class="py-3 px-4">Ticket</th>
                                    <th class="py-3 px-4">Type</th>
                                    <th class="py-3 px-4">Comment</th>
                                    <th class="py-3 px-4 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono text-xs sm:text-sm">
                                <template x-for="op in balanceOps" :key="op.ticket">
                                    <tr class="hover:bg-slate-50/70 transition">
                                        <td class="py-3 px-4 text-slate-500 text-xs" x-text="op.op_time"></td>
                                        <td class="py-3 px-4 text-slate-600" x-text="'#' + op.ticket"></td>
                                        <td class="py-3 px-4">
                                            <span :class="op.type === 'DEPOSIT' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'" class="px-2 py-0.5 rounded text-xs font-sans font-bold border" x-text="op.type"></span>
                                        </td>
                                        <td class="py-3 px-4 font-sans text-slate-600 text-xs" x-text="op.comment || '-'"></td>
                                        <td class="py-3 px-4 text-right font-bold" :class="op.type === 'DEPOSIT' ? 'text-emerald-600' : 'text-rose-600'" x-text="(op.type === 'DEPOSIT' ? '+' : '-') + formatMoney(op.amount)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>
        </template>
    </main>

    <!-- Alpine.js Logic & Smart Real-Time Sync -->
    <script>
        function tradingJournal() {
            return {
                loading: true,
                streamConnected: false,
                isFetching: false,
                maxSyncAgeSeconds: 90,
                fetchRequestId: 0,
                lastSyncStamp: '',
                account: null,
                accounts: [],
                selectedAccountNumber: '',
                stats: {},
                curve: [],
                openPositions: [],
                pendingOrders: [],
                history: [],
                symbols: [],
                balanceOps: [],
                
                activeTab: 'stats',
                showInUsd: false,
                chartMode: 'growth',
                searchSymbol: '',
                historyLimit: 30,
                hoverPoint: null,
                chartCoords: [],
                calendarYear: new Date().getFullYear(),
                calendarMonth: new Date().getMonth(),
                calendarMonthNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
                calendarInitialized: false,
                selectedCalendarDate: null,
                monthlyRecapMode: 'pct',
                currentTime: '',

                async init() {
                    this.selectedAccountNumber = localStorage.getItem('jySelectedTradingAccount') || '';
                    this.updateClock();
                    setInterval(() => this.updateClock(), 1000);
                    await this.fetchData();
                    this.startSmartRealtime();
                    window.addEventListener('resize', () => this.drawChart());
                },

                updateClock() {
                    const now = new Date();
                    const pad = n => String(n).padStart(2, '0');
                    this.currentTime = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
                },

                startSmartRealtime() {
                    setInterval(async () => {
                        this.updateConnectionStatus();
                        if (this.isFetching) return;
                        try {
                            const res = await fetch('check-sync.php?t=' + Date.now(), { cache: 'no-store' });
                            if (res.ok) {
                                const stamp = (await res.text()).trim();
                                if (stamp && stamp !== this.lastSyncStamp) {
                                    this.lastSyncStamp = stamp;
                                    await this.fetchData(true);
                                }
                            } else {
                                this.streamConnected = false;
                            }
                        } catch (e) {
                            this.streamConnected = false;
                        }
                    }, 500);
                },

                applyData(data) {
                    this.accounts = data.accounts || [];
                    this.selectedAccountNumber = String(data.account.account_number);
                    localStorage.setItem('jySelectedTradingAccount', this.selectedAccountNumber);
                    this.account = data.account;
                    this.updateConnectionStatus();
                    this.stats = data.stats;
                    this.curve = data.curve;
                    this.openPositions = data.open_positions || [];
                    this.pendingOrders = data.pending_orders || [];
                    this.history = data.history;
                    this.symbols = data.symbols;
                    this.balanceOps = data.balance_ops || [];
                    if (!this.calendarInitialized) {
                        this.goToLatestMonth();
                        this.calendarInitialized = true;
                    }
                    this.loading = false;
                    if (!this.hoverPoint) {
                        this.$nextTick(() => this.drawChart());
                    }
                },

                updateConnectionStatus() {
                    const lastSync = Number(this.account?.last_updated_epoch);
                    if (!Number.isFinite(lastSync) || lastSync <= 0) {
                        this.streamConnected = false;
                        return;
                    }
                    const ageSeconds = Date.now() / 1000 - lastSync;
                    this.streamConnected = ageSeconds >= -30 && ageSeconds <= this.maxSyncAgeSeconds;
                },

                async switchAccount() {
                    localStorage.setItem('jySelectedTradingAccount', this.selectedAccountNumber);
                    this.calendarInitialized = false;
                    this.selectedCalendarDate = null;
                    this.hoverPoint = null;
                    this.chartCoords = [];
                    this.searchSymbol = '';
                    this.isFetching = false;
                    this.fetchRequestId++;
                    await this.fetchData();
                },

                async fetchData(silent = false) {
                    if (this.isFetching) return;
                    this.isFetching = true;
                    const requestId = ++this.fetchRequestId;
                    const requestedAccount = this.selectedAccountNumber;
                    if (!silent) this.loading = true;
                    try {
                        const params = new URLSearchParams({ t: Date.now() });
                        if (requestedAccount) params.set('account', requestedAccount);
                        const res = await fetch('api-data.php?' + params.toString(), { cache: 'no-store' });
                        const data = await res.json();
                        if (requestId === this.fetchRequestId && data.status === 'success') {
                            this.applyData(data);
                        }
                    } catch (err) {
                        if (requestId === this.fetchRequestId) console.error('Gagal memuat data:', err);
                    } finally {
                        if (requestId === this.fetchRequestId) {
                            this.loading = false;
                            this.isFetching = false;
                        }
                    }
                },

                get filteredHistory() {
                    if (!this.searchSymbol.trim()) return this.history;
                    const q = this.searchSymbol.toLowerCase();
                    return this.history.filter(t => t.symbol.toLowerCase().includes(q));
                },

                get pendingOrdersSummary() {
                    return {
                        volume: this.pendingOrders.reduce((total, order) => total + (Number(order.volume) || 0), 0)
                    };
                },

                get openPositionsSummary() {
                    let totalVolume = 0;
                    let weightedPriceSum = 0;
                    let totalSwap = 0;
                    let totalProfit = 0;

                    for (const pos of this.openPositions) {
                        const vol = Number(pos.volume) || 0;
                        const openPrice = Number(pos.open_price) || 0;
                        totalVolume += vol;
                        weightedPriceSum += vol * openPrice;
                        totalSwap += Number(pos.swap) || 0;
                        totalProfit += Number(pos.profit) || 0;
                    }

                    return {
                        volume: totalVolume,
                        avgPrice: totalVolume > 0 ? weightedPriceSum / totalVolume : 0,
                        swap: totalSwap,
                        profit: totalProfit
                    };
                },

                netTradeProfit(tr) {
                    return Number(tr.profit) + Number(tr.commission) + Number(tr.swap);
                },

                formatMoney(val) {
                    let num = Number(val) || 0;
                    const isCent = Number(this.account?.is_cent) === 1;
                    if (isCent && this.showInUsd) {
                        num = num / 100;
                        return '$' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    }
                    const suffix = isCent ? ' USC' : ' ' + (this.account?.currency || 'USD');
                    return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + suffix;
                },

                formatSignedMoney(val) {
                    const num = Number(val) || 0;
                    const sign = num > 0 ? '+' : (num < 0 ? '-' : '');
                    return sign + this.formatMoney(Math.abs(num));
                },

                formatCellMoney(val) {
                    const num = Number(val) || 0;
                    const isCent = Number(this.account?.is_cent) === 1;
                    const sign = num > 0 ? '+' : (num < 0 ? '-' : '');
                    let abs = Math.abs(num);
                    if (isCent && this.showInUsd) {
                        abs = abs / 100;
                        return sign + '$' + abs.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    }
                    return sign + abs.toLocaleString('en-US', { minimumFractionDigits: isCent ? 0 : 2, maximumFractionDigits: 2 });
                },

                formatFullDate(dateStr) {
                    if (!dateStr) return '';
                    const parts = dateStr.split('-').map(Number);
                    if (parts.length !== 3) return dateStr;
                    const dt = new Date(parts[0], parts[1] - 1, parts[2]);
                    return new Intl.DateTimeFormat('id-ID', {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric'
                    }).format(dt);
                },

                get dailyProfitMap() {
                    const map = {};
                    for (const tr of this.history) {
                        const key = (tr.close_time || '').slice(0, 10);
                        if (!/^\d{4}-\d{2}-\d{2}$/.test(key)) continue;
                        const net = this.netTradeProfit(tr);
                        if (!map[key]) {
                            map[key] = { date: key, profit: 0, trades: 0, wins: 0, pips: 0, items: [] };
                        }
                        map[key].profit += net;
                        map[key].trades += 1;
                        if (net >= 0) map[key].wins += 1;
                        map[key].pips += Number(tr.pips) || 0;
                        map[key].items.push(tr);
                    }
                    return map;
                },

                get calendarYears() {
                    const years = this.history
                        .map(tr => Number((tr.close_time || '').slice(0, 4)))
                        .filter(year => Number.isFinite(year) && year > 0);
                    years.push(new Date().getFullYear(), Number(this.calendarYear));
                    const minYear = Math.min(...years);
                    const maxYear = Math.max(...years);
                    return Array.from({ length: maxYear - minYear + 1 }, (_, index) => minYear + index);
                },

                setCalendarMonth(month) {
                    this.calendarMonth = Number(month);
                    this.selectedCalendarDate = null;
                },

                setCalendarYear(year) {
                    this.calendarYear = Number(year);
                    this.selectedCalendarDate = null;
                },

                get calendarMonthLabel() {
                    return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' })
                        .format(new Date(this.calendarYear, this.calendarMonth, 1));
                },

                get calendarMonthStats() {
                    const map = this.dailyProfitMap;
                    const prefix = String(this.calendarYear) + '-' + String(this.calendarMonth + 1).padStart(2, '0') + '-';
                    let profit = 0;
                    let trades = 0;
                    let winDays = 0;
                    let lossDays = 0;
                    let tradingDays = 0;

                    for (const [dateKey, day] of Object.entries(map)) {
                        if (!dateKey.startsWith(prefix)) continue;
                        tradingDays += 1;
                        profit += day.profit;
                        trades += day.trades;
                        if (day.profit >= 0) winDays += 1;
                        else lossDays += 1;
                    }
                    return { profit, trades, winDays, lossDays, tradingDays };
                },

                get calendarDays() {
                    const map = this.dailyProfitMap;
                    const year = this.calendarYear;
                    const month = this.calendarMonth;
                    const daysInMonth = new Date(year, month + 1, 0).getDate();
                    const firstDay = new Date(year, month, 1).getDay();
                    const startOffset = (firstDay + 6) % 7; // Senin sebagai hari pertama
                    const totalCells = Math.ceil((startOffset + daysInMonth) / 7) * 7;

                    const now = new Date();
                    const todayStr = String(now.getFullYear()) + '-' +
                        String(now.getMonth() + 1).padStart(2, '0') + '-' +
                        String(now.getDate()).padStart(2, '0');
                    const monthPrefix = String(year) + '-' + String(month + 1).padStart(2, '0') + '-';

                    const cells = [];
                    for (let i = 0; i < totalCells; i++) {
                        const dayNum = i - startOffset + 1;
                        if (dayNum < 1 || dayNum > daysInMonth) {
                            cells.push({ key: 'pad-' + i, empty: true });
                            continue;
                        }
                        const dateStr = monthPrefix + String(dayNum).padStart(2, '0');
                        cells.push({
                            key: dateStr,
                            empty: false,
                            day: dayNum,
                            dateStr,
                            isToday: dateStr === todayStr,
                            data: map[dateStr] || null
                        });
                    }
                    return cells;
                },

                get selectedDayData() {
                    if (!this.selectedCalendarDate) return null;
                    return this.dailyProfitMap[this.selectedCalendarDate] || null;
                },

                prevMonth() {
                    if (this.calendarMonth === 0) {
                        this.calendarMonth = 11;
                        this.calendarYear -= 1;
                    } else {
                        this.calendarMonth -= 1;
                    }
                    this.selectedCalendarDate = null;
                },

                nextMonth() {
                    if (this.calendarMonth === 11) {
                        this.calendarMonth = 0;
                        this.calendarYear += 1;
                    } else {
                        this.calendarMonth += 1;
                    }
                    this.selectedCalendarDate = null;
                },

                goToLatestMonth() {
                    const latest = (this.history[0]?.close_time || '').slice(0, 10);
                    if (/^\d{4}-\d{2}-\d{2}$/.test(latest)) {
                        const parts = latest.split('-').map(Number);
                        this.calendarYear = parts[0];
                        this.calendarMonth = parts[1] - 1;
                    } else {
                        const now = new Date();
                        this.calendarYear = now.getFullYear();
                        this.calendarMonth = now.getMonth();
                    }
                    this.selectedCalendarDate = null;
                },

                selectCalendarDay(dateStr) {
                    this.selectedCalendarDate = (this.selectedCalendarDate === dateStr) ? null : dateStr;
                },

                jumpToCalendarMonth(year, month) {
                    this.calendarYear = year;
                    this.calendarMonth = month;
                    this.selectedCalendarDate = null;
                },

                get accountStartYM() {
                    const candidates = [];
                    const pushYm = (dtStr) => {
                        const ym = (dtStr || '').slice(0, 7);
                        if (/^\d{4}-\d{2}$/.test(ym)) candidates.push(ym);
                    };
                    for (const op of this.balanceOps) pushYm(op.op_time);
                    for (const tr of this.history) {
                        pushYm(tr.open_time);
                        pushYm(tr.close_time);
                    }
                    for (const pos of this.openPositions) pushYm(pos.open_time);
                    if (candidates.length === 0) {
                        pushYm(this.account?.last_updated);
                    }
                    if (candidates.length === 0) {
                        const now = new Date();
                        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
                    }
                    candidates.sort();
                    return candidates[0];
                },

                get accountStartLabel() {
                    const [y, m] = this.accountStartYM.split('-').map(Number);
                    return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' })
                        .format(new Date(y, m - 1, 1));
                },

                get monthlyRecapRows() {
                    const [startY, startM1] = this.accountStartYM.split('-').map(Number);
                    const startM = startM1 - 1;

                    const now = new Date();
                    let endY = now.getFullYear();
                    let endM = now.getMonth();

                    const tradeByMonth = {};
                    for (const tr of this.history) {
                        const ym = (tr.close_time || '').slice(0, 7);
                        if (!/^\d{4}-\d{2}$/.test(ym)) continue;
                        const [y, m1] = ym.split('-').map(Number);
                        const m = m1 - 1;
                        if (y > endY || (y === endY && m > endM)) { endY = y; endM = m; }
                        if (!tradeByMonth[ym]) tradeByMonth[ym] = { profit: 0, trades: 0 };
                        tradeByMonth[ym].profit += this.netTradeProfit(tr);
                        tradeByMonth[ym].trades += 1;
                    }

                    const opsByMonth = {};
                    for (const op of this.balanceOps) {
                        const ym = (op.op_time || '').slice(0, 7);
                        if (!/^\d{4}-\d{2}$/.test(ym)) continue;
                        const [y, m1] = ym.split('-').map(Number);
                        const m = m1 - 1;
                        if (y > endY || (y === endY && m > endM)) { endY = y; endM = m; }
                        if (!opsByMonth[ym]) opsByMonth[ym] = { deposit: 0, withdrawal: 0 };
                        const amt = Number(op.amount) || 0;
                        if (op.type === 'DEPOSIT') opsByMonth[ym].deposit += amt;
                        else opsByMonth[ym].withdrawal += amt;
                    }

                    let runningCapital = this.balanceOps.length === 0 ? (Number(this.stats?.initial_deposit) || 0) : 0;
                    const monthDataMap = {};

                    let y = startY;
                    let m = startM;
                    while (y < endY || (y === endY && m <= endM)) {
                        const ym = `${y}-${String(m + 1).padStart(2, '0')}`;
                        const trStat = tradeByMonth[ym] || { profit: 0, trades: 0 };
                        const opStat = opsByMonth[ym] || { deposit: 0, withdrawal: 0 };

                        const baseCapital = runningCapital + opStat.deposit;
                        const pct = baseCapital > 0 ? (trStat.profit / baseCapital) * 100 : 0;

                        monthDataMap[ym] = {
                            profit: trStat.profit,
                            trades: trStat.trades,
                            pct
                        };

                        runningCapital = Math.max(0, runningCapital + opStat.deposit - opStat.withdrawal + trStat.profit);

                        m += 1;
                        if (m > 11) { m = 0; y += 1; }
                    }

                    const rows = [];
                    for (let yr = startY; yr <= endY; yr++) {
                        const months = [];
                        let compoundFactor = 1;
                        let yearProfit = 0;
                        let yearTrades = 0;

                        for (let mo = 0; mo < 12; mo++) {
                            const ym = `${yr}-${String(mo + 1).padStart(2, '0')}`;
                            const afterStart = (yr > startY) || (mo >= startM);
                            const beforeEnd = (yr < endY) || (mo <= endM);
                            const active = afterStart && beforeEnd;
                            const md = monthDataMap[ym] || { profit: 0, trades: 0, pct: 0 };

                            if (active) {
                                compoundFactor *= (1 + md.pct / 100);
                                yearProfit += md.profit;
                                yearTrades += md.trades;
                            }

                            months.push({
                                key: ym,
                                month: mo,
                                active,
                                profit: md.profit,
                                trades: md.trades,
                                pct: md.pct
                            });
                        }

                        rows.push({
                            year: yr,
                            months,
                            yearPct: (compoundFactor - 1) * 100,
                            yearProfit,
                            trades: yearTrades
                        });
                    }
                    return rows;
                },

                formatDuration(sec) {
                    sec = Number(sec) || 0;
                    if (sec < 60) return sec + 'd';
                    const m = Math.floor(sec / 60);
                    if (m < 60) return m + 'm ' + (sec % 60) + 'd';
                    const h = Math.floor(m / 60);
                    if (h < 24) return h + 'j ' + (m % 60) + 'm';
                    const d = Math.floor(h / 24);
                    return d + 'h ' + (h % 24) + 'j';
                },

                drawChart() {
                    const canvas = document.getElementById('jyChart');
                    if (!canvas || this.curve.length === 0) return;

                    const dpr = window.devicePixelRatio || 1;
                    const rect = canvas.getBoundingClientRect();
                    canvas.width = rect.width * dpr;
                    canvas.height = rect.height * dpr;

                    const ctx = canvas.getContext('2d');
                    ctx.scale(dpr, dpr);

                    const w = rect.width;
                    const h = rect.height;

                    const isCent = Number(this.account?.is_cent) === 1;
                    const divisor = (this.chartMode === 'balance' && isCent && this.showInUsd) ? 100 : 1;

                    const values = this.curve.map(pt => (this.chartMode === 'growth' ? pt.growth : pt.balance / divisor));
                    let minVal = Math.min(...values);
                    let maxVal = Math.max(...values);
                    if (minVal === maxVal) { minVal -= 1; maxVal += 1; }
                    const range = maxVal - minVal;
                    minVal -= range * 0.08;
                    maxVal += range * 0.08;

                    ctx.font = '11px JetBrains Mono, monospace';
                    const gridSteps = 4;
                    const yLabels = [];
                    let maxYLabelW = 0;
                    for (let i = 0; i <= gridSteps; i++) {
                        const val = minVal + ((maxVal - minVal) / gridSteps) * i;
                        const label = this.chartMode === 'growth'
                            ? val.toFixed(1) + '%'
                            : (isCent && this.showInUsd ? '$' : '') + val.toLocaleString('en-US', { maximumFractionDigits: 0 });
                        yLabels.push({ val, label });
                        maxYLabelW = Math.max(maxYLabelW, ctx.measureText(label).width);
                    }

                    const pad = { top: 18, right: Math.max(64, Math.ceil(maxYLabelW) + 24), bottom: 32, left: 14 };
                    const plotW = w - pad.left - pad.right;
                    const plotH = h - pad.top - pad.bottom;

                    ctx.clearRect(0, 0, w, h);

                    // Horizontal grid & Right Y-Axis labels
                    ctx.strokeStyle = '#f1f5f9';
                    ctx.lineWidth = 1;
                    ctx.fillStyle = '#94a3b8';
                    ctx.textAlign = 'left';

                    for (let i = 0; i <= gridSteps; i++) {
                        const item = yLabels[i];
                        const y = pad.top + plotH - ((item.val - minVal) / (maxVal - minVal)) * plotH;

                        ctx.beginPath();
                        ctx.moveTo(pad.left, y);
                        ctx.lineTo(w - pad.right, y);
                        ctx.stroke();

                        ctx.fillText(item.label, w - pad.right + 10, y + 4);
                    }

                    this.chartCoords = this.curve.map((pt, idx) => {
                        const val = this.chartMode === 'growth' ? pt.growth : pt.balance / divisor;
                        const x = pad.left + (this.curve.length > 1 ? (idx / (this.curve.length - 1)) * plotW : plotW / 2);
                        const y = pad.top + plotH - ((val - minVal) / (maxVal - minVal)) * plotH;
                        return { x, y, data: pt };
                    });

                    // Vertical grid & X-Axis labels (collision-free)
                    const len = this.chartCoords.length;
                    ctx.font = '10px JetBrains Mono, monospace';
                    const minGap = 16;
                    const xTicksToDraw = [];

                    if (len === 1) {
                        const c = this.chartCoords[0];
                        xTicksToDraw.push({ c, label: c.data.date || ('#' + c.data.index), align: 'center' });
                    } else if (len > 1) {
                        const firstC = this.chartCoords[0];
                        const firstLabel = firstC.data.date || ('#' + firstC.data.index);
                        const firstRight = firstC.x + ctx.measureText(firstLabel).width;
                        xTicksToDraw.push({ c: firstC, label: firstLabel, align: 'left' });

                        const lastC = this.chartCoords[len - 1];
                        const lastLabel = lastC.data.date || ('#' + lastC.data.index);
                        const lastLeft = lastC.x - ctx.measureText(lastLabel).width;
                        const canDrawLast = lastLeft >= firstRight + minGap;

                        let prevRight = firstRight;
                        const rightBound = canDrawLast ? lastLeft : (w - pad.right);
                        const candidateCount = Math.max(2, Math.min(len, Math.floor(plotW / 120)));

                        for (let i = 1; i < candidateCount - 1; i++) {
                            const idx = Math.round((i / (candidateCount - 1)) * (len - 1));
                            if (idx <= 0 || idx >= len - 1) continue;
                            const c = this.chartCoords[idx];
                            const lbl = c.data.date || ('#' + c.data.index);
                            const halfW = ctx.measureText(lbl).width / 2;
                            if (c.x - halfW >= prevRight + minGap && c.x + halfW + minGap <= rightBound) {
                                xTicksToDraw.push({ c, label: lbl, align: 'center' });
                                prevRight = c.x + halfW;
                            }
                        }

                        if (canDrawLast) {
                            xTicksToDraw.push({ c: lastC, label: lastLabel, align: 'right' });
                        }
                    }

                    ctx.strokeStyle = '#f1f5f9';
                    ctx.fillStyle = '#94a3b8';
                    xTicksToDraw.forEach(({ c, label, align }) => {
                        ctx.beginPath();
                        ctx.moveTo(c.x, pad.top);
                        ctx.lineTo(c.x, pad.top + plotH);
                        ctx.stroke();

                        ctx.textAlign = align;
                        ctx.fillText(label, c.x, pad.top + plotH + 18);
                    });

                    // Axis border lines (bottom & right)
                    ctx.beginPath();
                    ctx.strokeStyle = '#e2e8f0';
                    ctx.lineWidth = 1;
                    ctx.moveTo(pad.left, pad.top + plotH);
                    ctx.lineTo(w - pad.right, pad.top + plotH);
                    ctx.moveTo(w - pad.right, pad.top);
                    ctx.lineTo(w - pad.right, pad.top + plotH);
                    ctx.stroke();

                    const grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
                    grad.addColorStop(0, 'rgba(79, 70, 229, 0.18)');
                    grad.addColorStop(1, 'rgba(79, 70, 229, 0.0)');

                    ctx.beginPath();
                    this.chartCoords.forEach((c, i) => {
                        if (i === 0) ctx.moveTo(c.x, c.y);
                        else ctx.lineTo(c.x, c.y);
                    });
                    ctx.lineTo(this.chartCoords[this.chartCoords.length - 1].x, pad.top + plotH);
                    ctx.lineTo(this.chartCoords[0].x, pad.top + plotH);
                    ctx.closePath();
                    ctx.fillStyle = grad;
                    ctx.fill();

                    ctx.beginPath();
                    ctx.strokeStyle = '#4f46e5';
                    ctx.lineWidth = 2.2;
                    ctx.lineJoin = 'round';
                    this.chartCoords.forEach((c, i) => {
                        if (i === 0) ctx.moveTo(c.x, c.y);
                        else ctx.lineTo(c.x, c.y);
                    });
                    ctx.stroke();

                    if (this.hoverPoint) {
                        const active = this.chartCoords.find(c => c.data.index === this.hoverPoint.index);
                        if (active) {
                            ctx.beginPath();
                            ctx.strokeStyle = '#cbd5e1';
                            ctx.setLineDash([4, 4]);
                            ctx.moveTo(active.x, pad.top);
                            ctx.lineTo(active.x, pad.top + plotH);
                            ctx.stroke();
                            ctx.setLineDash([]);

                            ctx.beginPath();
                            ctx.arc(active.x, active.y, 5, 0, Math.PI * 2);
                            ctx.fillStyle = '#4f46e5';
                            ctx.fill();
                            ctx.strokeStyle = '#ffffff';
                            ctx.lineWidth = 2;
                            ctx.stroke();
                        }
                    }
                },

                handleChartHover(e) {
                    if (this.chartCoords.length === 0) return;
                    const rect = e.target.getBoundingClientRect();
                    const mouseX = e.clientX - rect.left;

                    let closest = this.chartCoords[0];
                    let minDist = Math.abs(mouseX - closest.x);

                    for (let i = 1; i < this.chartCoords.length; i++) {
                        const dist = Math.abs(mouseX - this.chartCoords[i].x);
                        if (dist < minDist) {
                            minDist = dist;
                            closest = this.chartCoords[i];
                        }
                    }
                    this.hoverPoint = closest.data;
                    this.drawChart();
                }
            }
        }
    </script>
</body>
</html>

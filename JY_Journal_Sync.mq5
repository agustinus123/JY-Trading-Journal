//+------------------------------------------------------------------+
//|                                              JY_Journal_Sync.mq5 |
//|                                    Custom Trading Journal Sync   |
//+------------------------------------------------------------------+
#property copyright "Jhon Agustinus Yahya"
#property version   "1.40"
#property strict

//--- Input Parameters
input string InpApiUrl           = "https://your-domain.example/api-sync.php"; // URL Endpoint API
input string InpApiToken         = "CHANGE_ME_WITH_A_LONG_RANDOM_TOKEN";                      // Secret Token
input int    InpFallbackTimer    = 3;                                              // Interval cek state/retry (detik)
input int    InpHeartbeatSec     = 30;                                             // Heartbeat saat idle (detik, 0=nonaktif)
input int    InpMaxInitialTrades = 1000;                                           // Maks closed trades saat sync awal
input bool   InpIsCentAccount    = true;                                           // Apakah ini Akun Cent?

//--- Struct untuk agregasi deal per posisi
struct TradeAgg
{
   ulong    posId;
   string   symbol;
   string   tradeType;
   double   volume;
   double   openPrice;
   double   closePrice;
   double   commission;
   double   swap;
   double   profit;
   datetime openTime;
   datetime closeTime;
   string   comment;
   bool     hasIn;
   bool     hasOut;
};

//--- Global Variables
double   g_lastEquity          = -1.0;
double   g_lastBalance         = -1.0;
double   g_lastMargin          = -1.0;
int      g_lastPosTotal        = -1;
uint     g_lastSendTick        = 0;
datetime g_lastErrorLog        = 0;
datetime g_lastHeartbeatTime   = 0;
datetime g_lastHistoryTime     = 0;

bool     g_needFullHistory     = true;
bool     g_needIncrHistory     = false;
bool     g_needBalanceRecalc   = true;
bool     g_needRetry           = false;

double   g_cachedTotalDeposit    = 0.0;
double   g_cachedTotalWithdrawal = 0.0;

//+------------------------------------------------------------------+
//| Expert initialization function                                   |
//+------------------------------------------------------------------+
int OnInit()
{
   int timerSec = (InpFallbackTimer < 1) ? 1 : InpFallbackTimer;
   EventSetTimer(timerSec);
   Print("JY Journal Sync v1.40 aktif. Target URL: ", InpApiUrl);

   g_needFullHistory   = true;
   g_needIncrHistory   = false;
   g_needBalanceRecalc = true;
   g_needRetry         = false;

   SyncNow();

   return(INIT_SUCCEEDED);
}

//+------------------------------------------------------------------+
//| Expert deinitialization function                                 |
//+------------------------------------------------------------------+
void OnDeinit(const int reason)
{
   EventKillTimer();
}

//+------------------------------------------------------------------+
//| Tick function (Real-Time saat ada perubahan state)               |
//+------------------------------------------------------------------+
void OnTick()
{
   // Cek cooldown dulu sebelum membaca data akun/posisi agar super ringan
   if(GetTickCount() - g_lastSendTick < 500)
      return;

   if(HasStateChanged())
      SyncNow();
}

//+------------------------------------------------------------------+
//| Timer function (Hanya kirim jika berubah, retry, atau heartbeat) |
//+------------------------------------------------------------------+
void OnTimer()
{
   bool stateChanged = HasStateChanged();
   bool heartbeatDue = (InpHeartbeatSec > 0 && (TimeCurrent() - g_lastHeartbeatTime) >= InpHeartbeatSec);

   if(!stateChanged && !g_needRetry && !g_needFullHistory && !g_needIncrHistory && !heartbeatDue)
      return;

   SyncNow();
}

//+------------------------------------------------------------------+
//| Trade Transaction (Instan saat Open/Close/Modify/Deposit)        |
//+------------------------------------------------------------------+
void OnTradeTransaction(const MqlTradeTransaction& trans,
                        const MqlTradeRequest& request,
                        const MqlTradeResult& result)
{
   if(trans.type == TRADE_TRANSACTION_DEAL_ADD)
   {
      if(trans.deal_type == DEAL_TYPE_BALANCE    ||
         trans.deal_type == DEAL_TYPE_CREDIT     ||
         trans.deal_type == DEAL_TYPE_CHARGE     ||
         trans.deal_type == DEAL_TYPE_CORRECTION ||
         trans.deal_type == DEAL_TYPE_BONUS)
      {
         g_needIncrHistory   = true;
         g_needBalanceRecalc = true;
      }
      else if(trans.deal_type == DEAL_TYPE_BUY || trans.deal_type == DEAL_TYPE_SELL)
      {
         bool isClosing = true;
         if(trans.deal > 0 && HistoryDealSelect(trans.deal))
         {
            long entry = HistoryDealGetInteger(trans.deal, DEAL_ENTRY);
            if(entry == DEAL_ENTRY_IN)
               isClosing = false;
         }
         if(isClosing)
            g_needIncrHistory = true;
      }

      SyncNow();
   }
   else if(trans.type == TRADE_TRANSACTION_POSITION)
   {
      // Update SL/TP atau perubahan posisi terbuka tanpa scan history
      SyncNow();
   }
}

//+------------------------------------------------------------------+
//| Cek apakah state akun/posisi berubah                             |
//+------------------------------------------------------------------+
bool HasStateChanged()
{
   double currentEquity  = AccountInfoDouble(ACCOUNT_EQUITY);
   double currentBalance = AccountInfoDouble(ACCOUNT_BALANCE);
   double currentMargin  = AccountInfoDouble(ACCOUNT_MARGIN);
   int    currentPos     = PositionsTotal();

   if(currentBalance != g_lastBalance && g_lastBalance >= 0.0 && !g_needFullHistory)
      g_needIncrHistory = true;

   return(currentEquity  != g_lastEquity  ||
          currentBalance != g_lastBalance ||
          currentMargin  != g_lastMargin  ||
          currentPos     != g_lastPosTotal);
}

//+------------------------------------------------------------------+
//| Simpan state terakhir                                            |
//+------------------------------------------------------------------+
void UpdateLastState()
{
   g_lastEquity   = AccountInfoDouble(ACCOUNT_EQUITY);
   g_lastBalance  = AccountInfoDouble(ACCOUNT_BALANCE);
   g_lastMargin   = AccountInfoDouble(ACCOUNT_MARGIN);
   g_lastPosTotal = PositionsTotal();
}

//+------------------------------------------------------------------+
//| Sinkronisasi terpusat (mengelola state, mode history, dan retry) |
//+------------------------------------------------------------------+
void SyncNow()
{
   bool doFull = g_needFullHistory;
   bool doIncr = (!doFull && g_needIncrHistory);

   if(g_needBalanceRecalc)
   {
      CalculateDepositWithdrawal(g_cachedTotalDeposit, g_cachedTotalWithdrawal);
      g_needBalanceRecalc = false;
   }

   UpdateLastState();
   g_lastSendTick = GetTickCount();

   datetime syncTime = TimeCurrent();
   bool ok = SyncJournalData(doFull, doIncr, syncTime);

   if(ok)
   {
      g_needRetry         = false;
      g_lastHeartbeatTime = syncTime;

      if(doFull || doIncr)
      {
         g_needFullHistory = false;
         g_needIncrHistory = false;
         g_lastHistoryTime = syncTime;
      }
   }
   else
   {
      g_needRetry = true;
   }
}

//+------------------------------------------------------------------+
//| Fungsi Utama Pengumpul & Pengirim Data JSON                      |
//+------------------------------------------------------------------+
bool SyncJournalData(bool doFullHistory, bool doIncrHistory, datetime nowTime)
{
   string json = "{";
   json += "\"token\":\"" + EscapeJson(InpApiToken) + "\",";
   json += BuildAccountJson() + ",";
   json += BuildOpenPositionsJson() + ",";
   json += BuildPendingOrdersJson() + ",";

   if(doFullHistory)
   {
      int maxTrades = (InpMaxInitialTrades > 0) ? InpMaxInitialTrades : 1000;
      json += BuildClosedTradesFullJson(maxTrades) + ",";
      json += BuildBalanceOpsJson(D'2015.01.01 00:00:00');
   }
   else if(doIncrHistory)
   {
      datetime incrFrom = (g_lastHistoryTime > D'2015.01.01 00:05:00')
                          ? (g_lastHistoryTime - 300)
                          : D'2015.01.01 00:00:00';
      json += BuildClosedTradesIncrementalJson(incrFrom, nowTime) + ",";
      json += BuildBalanceOpsJson(incrFrom);
   }
   else
   {
      json += "\"closed_trades\":[],";
      json += "\"balance_ops\":[]";
   }

   json += "}";

   return SendHttpPost(json);
}

//+------------------------------------------------------------------+
//| 1. Bangun JSON Informasi Akun (pakai cache deposit/withdrawal)   |
//+------------------------------------------------------------------+
string BuildAccountJson()
{
   long   accNum   = AccountInfoInteger(ACCOUNT_LOGIN);
   string accName  = EscapeJson(AccountInfoString(ACCOUNT_NAME));
   string broker   = EscapeJson(AccountInfoString(ACCOUNT_COMPANY));
   string server   = EscapeJson(AccountInfoString(ACCOUNT_SERVER));
   string currency = EscapeJson(AccountInfoString(ACCOUNT_CURRENCY));
   long   leverage = AccountInfoInteger(ACCOUNT_LEVERAGE);
   double balance  = AccountInfoDouble(ACCOUNT_BALANCE);
   double equity   = AccountInfoDouble(ACCOUNT_EQUITY);
   double margin   = AccountInfoDouble(ACCOUNT_MARGIN);
   double freeMar  = AccountInfoDouble(ACCOUNT_MARGIN_FREE);
   double marLevel = AccountInfoDouble(ACCOUNT_MARGIN_LEVEL);
   double netDep   = g_cachedTotalDeposit - g_cachedTotalWithdrawal;

   string s = "\"account\":{";
   s += "\"account_number\":" + IntegerToString(accNum) + ",";
   s += "\"account_name\":\"" + accName + "\",";
   s += "\"broker\":\"" + broker + "\",";
   s += "\"server\":\"" + server + "\",";
   s += "\"currency\":\"" + currency + "\",";
   s += "\"leverage\":" + IntegerToString(leverage) + ",";
   s += "\"is_cent\":" + (InpIsCentAccount ? "1" : "0") + ",";
   s += "\"initial_deposit\":" + DoubleToString(netDep, 2) + ",";
   s += "\"total_deposit\":" + DoubleToString(g_cachedTotalDeposit, 2) + ",";
   s += "\"total_withdrawal\":" + DoubleToString(g_cachedTotalWithdrawal, 2) + ",";
   s += "\"balance\":" + DoubleToString(balance, 2) + ",";
   s += "\"equity\":" + DoubleToString(equity, 2) + ",";
   s += "\"margin\":" + DoubleToString(margin, 2) + ",";
   s += "\"free_margin\":" + DoubleToString(freeMar, 2) + ",";
   s += "\"margin_level\":" + DoubleToString(marLevel, 2);
   s += "}";
   return s;
}

//+------------------------------------------------------------------+
//| 2. Bangun JSON Posisi Terbuka (Open Positions)                   |
//+------------------------------------------------------------------+
string BuildOpenPositionsJson()
{
   string s = "\"open_positions\":[";
   int total = PositionsTotal();
   int count = 0;

   for(int i = 0; i < total; i++)
   {
      ulong ticket = PositionGetTicket(i);
      if(ticket > 0)
      {
         if(count > 0) s += ",";

         string symbol   = PositionGetString(POSITION_SYMBOL);
         long   posType  = PositionGetInteger(POSITION_TYPE);
         double volume   = PositionGetDouble(POSITION_VOLUME);
         datetime oTime  = (datetime)PositionGetInteger(POSITION_TIME);
         double oPrice   = PositionGetDouble(POSITION_PRICE_OPEN);
         double cPrice   = PositionGetDouble(POSITION_PRICE_CURRENT);
         double sl       = PositionGetDouble(POSITION_SL);
         double tp       = PositionGetDouble(POSITION_TP);
         double swap     = PositionGetDouble(POSITION_SWAP);
         double profit   = PositionGetDouble(POSITION_PROFIT);

         s += "{";
         s += "\"ticket\":" + IntegerToString(ticket) + ",";
         s += "\"symbol\":\"" + EscapeJson(symbol) + "\",";
         s += "\"type\":\"" + (posType == POSITION_TYPE_BUY ? "BUY" : "SELL") + "\",";
         s += "\"volume\":" + DoubleToString(volume, 2) + ",";
         s += "\"open_time\":\"" + FormatDateTime(oTime) + "\",";
         s += "\"open_price\":" + DoubleToString(oPrice, 5) + ",";
         s += "\"current_price\":" + DoubleToString(cPrice, 5) + ",";
         s += "\"sl\":" + DoubleToString(sl, 5) + ",";
         s += "\"tp\":" + DoubleToString(tp, 5) + ",";
         s += "\"swap\":" + DoubleToString(swap, 2) + ",";
         s += "\"profit\":" + DoubleToString(profit, 2);
         s += "}";
         count++;
      }
   }
   s += "]";
   return s;
}

//+------------------------------------------------------------------+
//| 3. Bangun JSON Pending Orders                                    |
//+------------------------------------------------------------------+
string PendingOrderTypeName(const ENUM_ORDER_TYPE type)
{
   switch(type)
   {
      case ORDER_TYPE_BUY_LIMIT:       return "BUY LIMIT";
      case ORDER_TYPE_SELL_LIMIT:      return "SELL LIMIT";
      case ORDER_TYPE_BUY_STOP:        return "BUY STOP";
      case ORDER_TYPE_SELL_STOP:       return "SELL STOP";
      case ORDER_TYPE_BUY_STOP_LIMIT:  return "BUY STOP LIMIT";
      case ORDER_TYPE_SELL_STOP_LIMIT: return "SELL STOP LIMIT";
      default:                         return "UNKNOWN";
   }
}

string BuildPendingOrdersJson()
{
   string s = "\"pending_orders\":[";
   int count = 0;
   for(int i = 0; i < OrdersTotal(); i++)
   {
      ulong ticket = OrderGetTicket(i);
      if(ticket == 0) continue;
      ENUM_ORDER_TYPE type = (ENUM_ORDER_TYPE)OrderGetInteger(ORDER_TYPE);
      if(type != ORDER_TYPE_BUY_LIMIT && type != ORDER_TYPE_SELL_LIMIT &&
         type != ORDER_TYPE_BUY_STOP && type != ORDER_TYPE_SELL_STOP &&
         type != ORDER_TYPE_BUY_STOP_LIMIT && type != ORDER_TYPE_SELL_STOP_LIMIT)
         continue;
      if(count > 0) s += ",";
      s += "{";
      s += "\"ticket\":" + IntegerToString(ticket) + ",";
      s += "\"symbol\":\"" + EscapeJson(OrderGetString(ORDER_SYMBOL)) + "\",";
      s += "\"type\":\"" + PendingOrderTypeName(type) + "\",";
      s += "\"volume\":" + DoubleToString(OrderGetDouble(ORDER_VOLUME_INITIAL), 2) + ",";
      s += "\"setup_time\":\"" + FormatDateTime((datetime)OrderGetInteger(ORDER_TIME_SETUP)) + "\",";
      s += "\"price\":" + DoubleToString(OrderGetDouble(ORDER_PRICE_OPEN), 5) + ",";
      s += "\"sl\":" + DoubleToString(OrderGetDouble(ORDER_SL), 5) + ",";
      s += "\"tp\":" + DoubleToString(OrderGetDouble(ORDER_TP), 5);
      s += "}";
      count++;
   }
   s += "]";
   return s;
}

//+------------------------------------------------------------------+
//| Helper Hash Table O(1) untuk deduplikasi DEAL_POSITION_ID        |
//+------------------------------------------------------------------+
int HashFindSlot(const ulong key, const ulong &keys[], const int mask)
{
   const ulong HASH_MULT = 2654435761;
   uint idx = (uint)(((key ^ (key >> 32)) * HASH_MULT) & (ulong)mask);
   while(keys[idx] != 0 && keys[idx] != key)
      idx = (idx + 1) & (uint)mask;
   return (int)idx;
}

//+------------------------------------------------------------------+
//| Helper inisialisasi struct TradeAgg                              |
//+------------------------------------------------------------------+
void ResetTradeAgg(TradeAgg &tr, const ulong posId)
{
   tr.posId      = posId;
   tr.symbol     = "";
   tr.tradeType  = "";
   tr.volume     = 0.0;
   tr.openPrice  = 0.0;
   tr.closePrice = 0.0;
   tr.commission = 0.0;
   tr.swap       = 0.0;
   tr.profit     = 0.0;
   tr.openTime   = 0;
   tr.closeTime  = 0;
   tr.comment    = "";
   tr.hasIn      = false;
   tr.hasOut     = false;
}

//+------------------------------------------------------------------+
//| Helper akumulasi 1 deal ke dalam struct TradeAgg                 |
//+------------------------------------------------------------------+
void AccumulateDealToAgg(TradeAgg &tr, const ulong dTicket)
{
   long entry = HistoryDealGetInteger(dTicket, DEAL_ENTRY);
   long dType = HistoryDealGetInteger(dTicket, DEAL_TYPE);

   if(entry == DEAL_ENTRY_IN)
   {
      if(!tr.hasIn)
      {
         tr.symbol    = HistoryDealGetString(dTicket, DEAL_SYMBOL);
         tr.tradeType = (dType == DEAL_TYPE_BUY) ? "BUY" : "SELL";
         tr.openPrice = HistoryDealGetDouble(dTicket, DEAL_PRICE);
         tr.openTime  = (datetime)HistoryDealGetInteger(dTicket, DEAL_TIME);
         tr.comment   = HistoryDealGetString(dTicket, DEAL_COMMENT);
         tr.hasIn     = true;
      }
      tr.volume     += HistoryDealGetDouble(dTicket, DEAL_VOLUME);
      tr.commission += HistoryDealGetDouble(dTicket, DEAL_COMMISSION);
      tr.swap       += HistoryDealGetDouble(dTicket, DEAL_SWAP);
   }
   else if(entry == DEAL_ENTRY_OUT || entry == DEAL_ENTRY_INOUT)
   {
      tr.closePrice  = HistoryDealGetDouble(dTicket, DEAL_PRICE);
      tr.closeTime   = (datetime)HistoryDealGetInteger(dTicket, DEAL_TIME);
      tr.commission += HistoryDealGetDouble(dTicket, DEAL_COMMISSION);
      tr.swap       += HistoryDealGetDouble(dTicket, DEAL_SWAP);
      tr.profit     += HistoryDealGetDouble(dTicket, DEAL_PROFIT);
      tr.hasOut      = true;
   }
}

//+------------------------------------------------------------------+
//| Helper serialisasi 1 closed trade menjadi JSON                   |
//+------------------------------------------------------------------+
string BuildSingleTradeJson(const TradeAgg &tr)
{
   int    digits        = (int)SymbolInfoInteger(tr.symbol, SYMBOL_DIGITS);
   double point         = SymbolInfoDouble(tr.symbol, SYMBOL_POINT);
   double pipMultiplier = (digits == 3 || digits == 5 || digits == 2) ? 10.0 : 1.0;
   if(StringFind(tr.symbol, "XAU") >= 0 && digits == 2)
      pipMultiplier = 10.0;

   double priceDiff = (tr.tradeType == "BUY")
                      ? (tr.closePrice - tr.openPrice)
                      : (tr.openPrice - tr.closePrice);
   double pips      = (point > 0) ? (priceDiff / (point * pipMultiplier)) : 0.0;
   long   duration  = (long)(tr.closeTime - tr.openTime);

   string s = "{";
   s += "\"ticket\":" + IntegerToString(tr.posId) + ",";
   s += "\"symbol\":\"" + EscapeJson(tr.symbol) + "\",";
   s += "\"type\":\"" + tr.tradeType + "\",";
   s += "\"volume\":" + DoubleToString(tr.volume, 2) + ",";
   s += "\"open_time\":\"" + FormatDateTime(tr.openTime) + "\",";
   s += "\"close_time\":\"" + FormatDateTime(tr.closeTime) + "\",";
   s += "\"open_price\":" + DoubleToString(tr.openPrice, 5) + ",";
   s += "\"close_price\":" + DoubleToString(tr.closePrice, 5) + ",";
   s += "\"sl\":0,";
   s += "\"tp\":0,";
   s += "\"commission\":" + DoubleToString(tr.commission, 2) + ",";
   s += "\"swap\":" + DoubleToString(tr.swap, 2) + ",";
   s += "\"profit\":" + DoubleToString(tr.profit, 2) + ",";
   s += "\"pips\":" + DoubleToString(pips, 1) + ",";
   s += "\"duration_seconds\":" + IntegerToString(duration) + ",";
   s += "\"comment\":\"" + EscapeJson(tr.comment) + "\"";
   s += "}";
   return s;
}

//+------------------------------------------------------------------+
//| 3A. Full Sync Closed Trades (1x HistorySelect + Hash Table O(1)) |
//+------------------------------------------------------------------+
string BuildClosedTradesFullJson(int maxTrades)
{
   datetime fromDate = D'2015.01.01 00:00:00';
   datetime toDate   = TimeCurrent() + 86400;

   if(!HistorySelect(fromDate, toDate))
      return "\"closed_trades\":[]";

   int totalDeals = HistoryDealsTotal();
   if(totalDeals <= 0)
      return "\"closed_trades\":[]";

   int tableSize = 64;
   int targetMin = maxTrades * 4;
   while(tableSize < targetMin)
      tableSize *= 2;
   int mask = tableSize - 1;

   ulong hashKeys[];
   int   hashVals[];
   ArrayResize(hashKeys, tableSize);
   ArrayResize(hashVals, tableSize);
   ArrayInitialize(hashKeys, 0);
   ArrayInitialize(hashVals, -1);

   TradeAgg agg[];

   // Pass 1 (mundur): ambil maksimal maxTrades posId terbaru dalam O(1)
   for(int i = totalDeals - 1; i >= 0; i--)
   {
      ulong dealTicket = HistoryDealGetTicket(i);
      if(dealTicket == 0) continue;

      long entry = HistoryDealGetInteger(dealTicket, DEAL_ENTRY);
      long type  = HistoryDealGetInteger(dealTicket, DEAL_TYPE);

      if((entry == DEAL_ENTRY_OUT || entry == DEAL_ENTRY_INOUT) &&
         (type == DEAL_TYPE_BUY || type == DEAL_TYPE_SELL))
      {
         ulong posId = (ulong)HistoryDealGetInteger(dealTicket, DEAL_POSITION_ID);
         if(posId == 0) continue;

         int slot = HashFindSlot(posId, hashKeys, mask);
         if(hashKeys[slot] == 0)
         {
            int idx = ArraySize(agg);
            if(idx >= maxTrades)
               break;

            ArrayResize(agg, idx + 1, 128);
            ResetTradeAgg(agg[idx], posId);
            hashKeys[slot] = posId;
            hashVals[slot] = idx;
         }
      }
   }

   if(ArraySize(agg) == 0)
      return "\"closed_trades\":[]";

   // Pass 2 (maju): agregasi seluruh deal IN/OUT di memori tanpa HistorySelectByPosition()
   for(int i = 0; i < totalDeals; i++)
   {
      ulong dealTicket = HistoryDealGetTicket(i);
      if(dealTicket == 0) continue;

      ulong posId = (ulong)HistoryDealGetInteger(dealTicket, DEAL_POSITION_ID);
      if(posId == 0) continue;

      int slot = HashFindSlot(posId, hashKeys, mask);
      if(hashKeys[slot] == 0) continue;

      AccumulateDealToAgg(agg[hashVals[slot]], dealTicket);
   }

   string s = "\"closed_trades\":[";
   int count = 0;
   for(int i = 0; i < ArraySize(agg); i++)
   {
      if(agg[i].hasIn && agg[i].hasOut && agg[i].openTime > 0 && agg[i].closeTime > 0 && agg[i].symbol != "")
      {
         if(count > 0) s += ",";
         s += BuildSingleTradeJson(agg[i]);
         count++;
      }
   }
   s += "]";
   return s;
}

//+------------------------------------------------------------------+
//| 3B. Incremental Sync Closed Trades (hanya posisi baru tertutup) |
//+------------------------------------------------------------------+
string BuildClosedTradesIncrementalJson(datetime fromDate, datetime nowTime)
{
   datetime toDate = nowTime + 86400;
   if(!HistorySelect(fromDate, toDate))
      return "\"closed_trades\":[]";

   int totalDeals = HistoryDealsTotal();
   ulong posIds[];

   for(int i = totalDeals - 1; i >= 0; i--)
   {
      ulong dealTicket = HistoryDealGetTicket(i);
      if(dealTicket == 0) continue;

      long entry = HistoryDealGetInteger(dealTicket, DEAL_ENTRY);
      long type  = HistoryDealGetInteger(dealTicket, DEAL_TYPE);

      if((entry == DEAL_ENTRY_OUT || entry == DEAL_ENTRY_INOUT) &&
         (type == DEAL_TYPE_BUY || type == DEAL_TYPE_SELL))
      {
         ulong posId = (ulong)HistoryDealGetInteger(dealTicket, DEAL_POSITION_ID);
         if(posId == 0) continue;

         bool exists = false;
         for(int j = 0; j < ArraySize(posIds); j++)
         {
            if(posIds[j] == posId) { exists = true; break; }
         }
         if(!exists)
         {
            int sz = ArraySize(posIds);
            ArrayResize(posIds, sz + 1, 16);
            posIds[sz] = posId;
         }
      }
   }

   string s = "\"closed_trades\":[";
   int count = 0;

   for(int i = 0; i < ArraySize(posIds); i++)
   {
      if(!HistorySelectByPosition(posIds[i])) continue;

      int dealsInPos = HistoryDealsTotal();
      if(dealsInPos < 2) continue;

      TradeAgg tr;
      ResetTradeAgg(tr, posIds[i]);

      for(int d = 0; d < dealsInPos; d++)
      {
         ulong dTicket = HistoryDealGetTicket(d);
         if(dTicket > 0)
            AccumulateDealToAgg(tr, dTicket);
      }

      if(tr.hasIn && tr.hasOut && tr.openTime > 0 && tr.closeTime > 0 && tr.symbol != "")
      {
         if(count > 0) s += ",";
         s += BuildSingleTradeJson(tr);
         count++;
      }
   }

   s += "]";
   return s;
}

//+------------------------------------------------------------------+
//| 4. Bangun JSON Riwayat Deposit & Withdrawal                      |
//+------------------------------------------------------------------+
string BuildBalanceOpsJson(datetime fromDate)
{
   datetime toDate = TimeCurrent() + 86400;

   if(!HistorySelect(fromDate, toDate))
      return "\"balance_ops\":[]";

   int total = HistoryDealsTotal();
   string s = "\"balance_ops\":[";
   int count = 0;

   for(int i = 0; i < total; i++)
   {
      ulong ticket = HistoryDealGetTicket(i);
      if(ticket == 0) continue;

      if(HistoryDealGetInteger(ticket, DEAL_TYPE) == DEAL_TYPE_BALANCE)
      {
         double val     = HistoryDealGetDouble(ticket, DEAL_PROFIT);
         datetime opDt  = (datetime)HistoryDealGetInteger(ticket, DEAL_TIME);
         string comment = HistoryDealGetString(ticket, DEAL_COMMENT);
         string opType  = (val >= 0) ? "DEPOSIT" : "WITHDRAWAL";

         if(count > 0) s += ",";
         s += "{";
         s += "\"ticket\":" + IntegerToString(ticket) + ",";
         s += "\"type\":\"" + opType + "\",";
         s += "\"amount\":" + DoubleToString(MathAbs(val), 2) + ",";
         s += "\"op_time\":\"" + FormatDateTime(opDt) + "\",";
         s += "\"comment\":\"" + EscapeJson(comment) + "\"";
         s += "}";
         count++;
      }
   }
   s += "]";
   return s;
}

//+------------------------------------------------------------------+
//| Hitung Total Deposit & Withdrawal Terpisah (di-cache)            |
//+------------------------------------------------------------------+
void CalculateDepositWithdrawal(double &totalDeposit, double &totalWithdrawal)
{
   totalDeposit    = 0.0;
   totalWithdrawal = 0.0;

   datetime fromDate = D'2015.01.01 00:00:00';
   datetime toDate   = TimeCurrent() + 86400;

   if(!HistorySelect(fromDate, toDate)) return;

   int total = HistoryDealsTotal();
   for(int i = 0; i < total; i++)
   {
      ulong ticket = HistoryDealGetTicket(i);
      if(ticket == 0) continue;

      if(HistoryDealGetInteger(ticket, DEAL_TYPE) == DEAL_TYPE_BALANCE)
      {
         double val = HistoryDealGetDouble(ticket, DEAL_PROFIT);
         if(val >= 0)
            totalDeposit += val;
         else
            totalWithdrawal += MathAbs(val);
      }
   }
}

//+------------------------------------------------------------------+
//| Kirim HTTP POST ke Web Server (Kompatibel OpenLiteSpeed)         |
//+------------------------------------------------------------------+
bool SendHttpPost(string jsonPayload)
{
   // Sertakan token di URL query agar tidak di-strip oleh OpenLiteSpeed
   string targetUrl = InpApiUrl + "?token=" + InpApiToken;
   string headers   = "Content-Type: application/json\r\n";
   char postData[], result[];
   string resultHeaders;

   int len = StringToCharArray(jsonPayload, postData, 0, WHOLE_ARRAY, CP_UTF8);
   if(len > 0) ArrayResize(postData, len - 1);

   ResetLastError();
   int res = WebRequest("POST", targetUrl, headers, 3000, postData, result, resultHeaders);

   if(res == -1)
   {
      if(TimeCurrent() - g_lastErrorLog >= 10)
      {
         Print("Error WebRequest! Pastikan URL '", InpApiUrl, "' sudah ditambahkan di Tools -> Options -> Expert Advisors. Error: ", GetLastError());
         g_lastErrorLog = TimeCurrent();
      }
      return false;
   }
   else if(res != 200)
   {
      if(TimeCurrent() - g_lastErrorLog >= 10)
      {
         Print("Gagal Sync API. HTTP Status: ", res, " | Response: ", CharArrayToString(result));
         g_lastErrorLog = TimeCurrent();
      }
      return false;
   }

   return true;
}

//+------------------------------------------------------------------+
//| Helper Format Tanggal MySQL (YYYY-MM-DD HH:MM:SS)                |
//+------------------------------------------------------------------+
string FormatDateTime(datetime dt)
{
   MqlDateTime mdt;
   TimeToStruct(dt, mdt);
   return StringFormat("%04d-%02d-%02d %02d:%02d:%02d",
                       mdt.year, mdt.mon, mdt.day, mdt.hour, mdt.min, mdt.sec);
}

//+------------------------------------------------------------------+
//| Helper Escape Karakter Khusus JSON                               |
//+------------------------------------------------------------------+
string EscapeJson(string text)
{
   StringReplace(text, "\\", "\\\\");
   StringReplace(text, "\"", "\\\"");
   StringReplace(text, "\n", " ");
   StringReplace(text, "\r", " ");
   return text;
}

<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

/** Read-only test-ledger snapshot; not a bank or Stripe reconciliation. */
final class FinancialIntegrity
{
    public static function checks():array
    {
        // One statement gives all checks the same committed PostgreSQL snapshot.
        // Return aggregate counts only, with no customer or provider identifiers.
        $row=DB::selectOne(<<<'SQL'
SELECT
 (SELECT count(*) FROM wallets w
  LEFT JOIN (SELECT user_id,sum(amount_cents) AS total FROM wallet_entries GROUP BY user_id) l ON l.user_id=w.user_id
  WHERE w.balance_cents<0 OR w.balance_cents<>coalesce(l.total,0)) AS wallet_balance_mismatches,
 (SELECT count(*) FROM wallet_entries e WHERE NOT EXISTS (SELECT 1 FROM wallets w WHERE w.user_id=e.user_id)) AS orphan_wallet_entries,
 (SELECT count(*) FROM commerce_orders o
  LEFT JOIN wallet_entries e ON e.reference=concat('stripe:',o.id)
  WHERE o.kind='wallet' AND o.status='paid' AND
  (e.id IS NULL OR e.user_id<>o.user_id OR e.kind<>'topup' OR e.amount_cents<>o.subtotal_cents OR o.total_cents IS DISTINCT FROM o.subtotal_cents OR o.payment_intent IS NULL)) AS funding_mismatches,
 (SELECT count(*) FROM wallet_entries e WHERE e.kind='topup' AND NOT EXISTS
  (SELECT 1 FROM commerce_orders o WHERE e.reference=concat('stripe:',o.id) AND o.kind='wallet' AND o.status='paid' AND o.user_id=e.user_id AND o.subtotal_cents=e.amount_cents)) AS orphan_funding_entries,
 (SELECT count(*) FROM wallet_refunds r JOIN commerce_orders o ON o.id=r.order_id
  LEFT JOIN wallet_entries e ON e.reference=concat('refund:',r.refund_id)
  WHERE o.kind<>'wallet' OR o.status<>'paid' OR r.amount_cents<=0 OR e.id IS NULL OR e.user_id<>o.user_id OR e.kind<>'wallet_refund' OR e.amount_cents<>-r.amount_cents) AS refund_mismatches,
 (SELECT count(*) FROM wallet_disputes d JOIN commerce_orders o ON o.id=d.order_id
  LEFT JOIN wallet_entries e ON e.reference=concat('dispute:',d.dispute_id)
  WHERE o.kind<>'wallet' OR o.status<>'paid' OR d.amount_cents<=0 OR d.outcome NOT IN ('won','lost')
  OR (d.outcome='won' AND (d.debited_cents<>0 OR e.id IS NOT NULL))
  OR (d.outcome='lost' AND (d.debited_cents<>d.amount_cents OR e.id IS NULL OR e.user_id<>o.user_id OR e.kind<>'wallet_dispute' OR e.amount_cents<>-d.debited_cents))) AS dispute_mismatches,
 (SELECT count(*) FROM wallet_entries e WHERE
  (e.kind='wallet_refund' AND NOT EXISTS (SELECT 1 FROM wallet_refunds r WHERE e.reference=concat('refund:',r.refund_id)))
  OR (e.kind='wallet_dispute' AND NOT EXISTS (SELECT 1 FROM wallet_disputes d WHERE e.reference=concat('dispute:',d.dispute_id) AND d.outcome='lost'))) AS orphan_reversal_entries,
 (SELECT count(*) FROM commerce_orders o
  LEFT JOIN (SELECT order_id,sum(amount_cents) AS total FROM wallet_refunds GROUP BY order_id) r ON r.order_id=o.id
  LEFT JOIN (SELECT order_id,sum(debited_cents) AS total FROM wallet_disputes GROUP BY order_id) d ON d.order_id=o.id
  WHERE coalesce(r.total,0)+coalesce(d.total,0)>o.subtotal_cents
  OR (r.order_id IS NOT NULL AND d.order_id IS NOT NULL)) AS reversal_overlaps,
 (SELECT count(*) FROM artists a
  LEFT JOIN (SELECT artist_id,sum(amount_cents) AS total FROM royalty_entries GROUP BY artist_id) e ON e.artist_id=a.id
  JOIN (SELECT artist_id,sum(amount_cents) AS total FROM label_payouts WHERE status IN ('reserved','settled_test') GROUP BY artist_id) p ON p.artist_id=a.id
  WHERE p.total>coalesce(e.total,0)) AS payout_overcommitments,
 (SELECT count(*) FROM payment_reviews WHERE resolved_at IS NULL) AS unresolved_reviews,
 (SELECT count(*) FROM stripe_operations WHERE status='pending') AS pending_refund_operations,
 (SELECT count(*) FROM stripe_dispute_actions WHERE status='pending') AS pending_dispute_operations
SQL);
        if(!$row)throw new \RuntimeException('Ledger snapshot unavailable.');
        return array_map(static fn($value)=>(int)$value,(array)$row);
    }

    public static function clear():bool
    {
        foreach(self::checks() as $count)if($count!==0)return false;
        return true;
    }
}

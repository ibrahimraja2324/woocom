<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter($tag,$fn,$priority=10,$accepted=1) { $GLOBALS['ps_filters'][$tag][] = [$fn,$accepted]; }
function apply_filters($tag,$value,...$args) { foreach ($GLOBALS['ps_filters'][$tag] ?? [] as [$fn,$n]) $value=$fn(...array_slice(array_merge([$value],$args),0,$n)); return $value; }
require __DIR__.'/../packsplit/packsplit.php';
function check($ok,$message) { if (!$ok) throw new RuntimeException($message); }
$orders=[];
foreach ([9,8,7,6,5,4,3,2,1] as $i=>$n) $orders[]=['id'=>$i+1,'items'=>$n,'lines'=>($i%3)+1];
check(array_keys(packsplit_metrics())===['orders'],'free metrics');
check(array_column(packsplit_balance($orders,3,'orders'),'load')===[3,3,3],'free balance');
try { packsplit_balance($orders,2,'items'); throw new RuntimeException('free accepted premium metric'); } catch (InvalidArgumentException $e) {}
require __DIR__.'/../packsplit-pro/packsplit-pro.php';
foreach (['orders','items','lines'] as $metric) {
 foreach ([1,2,4,20] as $count) {
  $bins=packsplit_balance($orders,$count,$metric);
  check(count($bins)===$count,'bin count');
  $ids=[];$total=0;
  foreach($bins as $bin) {
   $expected=0;
   foreach($bin['orders'] as $o) {$ids[]=$o['id'];$expected += $metric==='orders'?1:$o[$metric];}
   check($expected===$bin['load'],'bin load');
   $total+=$expected;
  }
  sort($ids);check($ids===range(1,9),'unique coverage');
  check($bins===packsplit_balance(array_reverse($orders),$count,$metric),'determinism');
  check($total===($metric==='orders'?9:array_sum(array_column($orders,$metric))),'total');
 }
}
check(array_column(packsplit_balance($orders,3,'items'),'load')===[16,15,14],'known greedy result');
check(array_column(packsplit_balance([],3,'items'),'load')===[0,0,0],'empty');
foreach([[0,'items'],[21,'items'],[2,'invalid']] as [$n,$m]) {
 try {packsplit_balance($orders,$n,$m);throw new RuntimeException('invalid accepted');} catch(InvalidArgumentException $e){}
}
echo "PASS: 12 balancing scenarios, known result, empty input and 3 invalid settings\n";

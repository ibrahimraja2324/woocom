<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
require __DIR__.'/../packsplit/packsplit.php';
function check($ok,$message) { if (!$ok) throw new RuntimeException($message); }
$orders=[];
foreach ([9,8,7,6,5,4,3,2,1] as $i=>$n) $orders[]=['id'=>$i+1,'items'=>$n,'lines'=>($i%3)+1];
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

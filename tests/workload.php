<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
function register_activation_hook(...$args) {}
require __DIR__.'/../packsplit-pro/packsplit-pro.php';
function check($condition,$label) {
    if (!$condition) {fwrite(STDERR,"FAIL: $label\n");exit(1);}
    echo "PASS: $label\n";
}
$s=['rows'=>[['qty'=>7],['qty'=>3],['qty'=>8]]];
check(pwpro_remaining_weight($s,[1],'items')==17,'partial quantity');
check(pwpro_remaining_weight($s,[7,0,0],'lines')==2,'completed line excluded');
check(pwpro_remaining_weight($s,[7,3,8],'items')==0,'all verified');
check(pwpro_remaining_weight($s,[7,3,8],'orders')==1,'outstanding order count');
$o=[['id'=>1,'items'=>20,'lines'=>2],['id'=>2,'items'=>10,'lines'=>1],['id'=>3,'items'=>10,'lines'=>1]];
$b=pwpro_balance_workload($o,[60,30,10,0],'items');
check(array_column($b,'load')==[60,30,30,20],'existing load considered');
check(array_column($b,'existing')==[60,30,10,0],'baseline preserved');
check($b===pwpro_balance_workload(array_reverse($o),[60,30,10,0],'items'),'deterministic');
check(array_sum(array_map(static function($x){return count($x['orders']);},$b))===3,'all new orders assigned');
check(array_column(pwpro_balance_workload([], [4,2],'lines'),'load')==[4,2],'empty incoming');

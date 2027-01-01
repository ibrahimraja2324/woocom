<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
function add_filter(...$args){}
function register_activation_hook(...$args){}
require __DIR__.'/../packsplit-pro/packsplit-pro.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
$c=[['id'=>1,'from'=>0,'weight'=>20,'revision'=>0],['id'=>2,'from'=>0,'weight'=>10,'revision'=>0]];
$r=pwpro_redistribute_loads([80,20],$c);
check($r['after']==[50,50],'balance improves');
check(count($r['moves'])===2,'two safe moves');
check(array_sum($r['after'])===100,'workload conserved');
check($r===pwpro_redistribute_loads([80,20],$c),'deterministic');
check(pwpro_redistribute_loads([50,50],$c)['moves']===[],'balanced workload unchanged');
check(pwpro_redistribute_loads([80,20],[])['moves']===[],'no eligible orders unchanged');
check(pwpro_redistribute_loads([55,45],$c)['moves']===[],'reject non-improving moves');

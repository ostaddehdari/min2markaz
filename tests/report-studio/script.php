<?php
require_once __DIR__.'/../../app/Services/ReportScript.php';
function verify($value,$message){if(!$value)throw new RuntimeException($message);echo 'PASS '.$message."\n";}
$engine=new App\Services\ReportScript;
$tables=['people'=>[['id'=>1,'name'=>'علی'],['id'=>2,'name'=>'مریم']],'test_attempts'=>[['person_id'=>1,'test_code'=>'man','score'=>0,'status'=>'submitted','scoring_status'=>'scored'],['person_id'=>1,'test_code'=>'mardom','score'=>40,'status'=>'submitted','scoring_status'=>'scored'],['person_id'=>2,'test_code'=>'man','score'=>50,'status'=>'submitted','scoring_status'=>'scored']]];
$code=<<<'CODE'
let boy = tblOne("people", [["id", inputs.boy_id]]);
function checkTest(personId, code) {
  let attempts = tbl("test_attempts", {where:{and:[["person_id","=",personId],["test_code","=",code]]}, orderBy:[["score","desc"]]});
  let completed = attempts.find(a => a.status === "submitted" && a.scoring_status === "scored");
  return {test:code, completed:completed != null, score:completed?.score ?? null};
}
let tests = ["man","mardom"].map(t => checkTest(boy.id,t));
emit("name",boy.name);
emit("ready",tests.every(t => t.completed));
emit("zero",tests[0].score);
emit("group",tblGroup("test_attempts",["test_code"],"score"));
let total = 0;
for (let row of tests) { total = total + row.score; }
if (total > 0) { emit("total",total); } else { emit("total",null); }
emit("spread",[...tests, {test:"extra"}]);
emit("nested",tbl("test_attempts",{where:{and:[["person_id","=",1],{or:[["test_code","=","man"],["test_code","=","mardom"]]}]}}));
CODE;
$r=$engine->run($code,$tables,['boy_id'=>1]);
verify($r['variables']['name']==='علی'&&$r['variables']['ready']===true&&$r['variables']['zero']===0,'functions, map/find/every, inputs and valid zero');
verify($r['variables']['total']===40.0&&count($r['variables']['spread'])===3,'bounded for-of, branches and array spread');
verify(count($r['variables']['nested'])===2&&$r['variables']['group'][0]['avg']==25,'grouped AND/OR and group aggregates');
verify($engine->run('emit("v", false ? 1/0 : 7);')['variables']['v']===7.0,'lazy branch evaluation');
verify($engine->run('emit("v", tblJoin("a","b","id","id","left"));',['a'=>[['id'=>1],['id'=>2]],'b'=>[['id'=>1,'title'=>'ok']]])['variables']['v'][1]['title']===null,'left join preserves unmatched rows');
foreach(['system("id");','emit("x", inputs.constructor());','while(true) {}','emit("x", 1/0);','emit("x", missing);'] as $bad){try{$engine->run($bad);throw new RuntimeException('unsafe code accepted');}catch(InvalidArgumentException $e){verify(str_contains($e->getMessage(),'خط'),'rejects invalid or unsafe script');}}
echo "SCRIPT CHECKS COMPLETE\n";

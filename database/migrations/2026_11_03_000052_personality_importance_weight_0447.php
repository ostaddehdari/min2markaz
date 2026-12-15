<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
use App\Services\PersonalityReportStudio446;
use App\Services\ReportScript;

/** 0.44.7: add editable importance weight to the two existing personality report templates. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('report_reference_tables') || !Schema::hasTable('assessment_report_templates')) return;
        $raw=json_decode(file_get_contents(resource_path('personality/man_mardom_external_tables.json')),true,512,JSON_THROW_ON_ERROR);
        $defaultWeights=[];
        foreach (($raw['tables']['question_weights']??[]) as $record)
            $defaultWeights[(int)$record['analysis_slot_id']]=(int)$record['weight'];
        if (count($defaultWeights)!==75 || array_sum($defaultWeights)!==475)
            throw new \RuntimeException('Personality importance weights are missing or their baseline checksum changed.');
        $previous=file_get_contents(resource_path('personality/personality_main_0446.script'));
        $updated=file_get_contents(resource_path('personality/personality_main_0447.script'));
        app(ReportScript::class)->compile($updated);
        $columnsColumn=['key'=>'weight','title'=>'ضریب اهمیت','type'=>'number'];
        foreach (DB::table('report_reference_tables')->where('name','mm_traits_75')->pluck('centre_id') as $centreId) {
            DB::transaction(function() use($centreId,$defaultWeights,$columnsColumn,$previous,$updated) {
                $table=DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name','mm_traits_75')->lockForUpdate()->first();
                if (!$table) return;
                $columns=json_decode($table->columns,true,512,JSON_THROW_ON_ERROR);
                $rows=json_decode($table->rows,true,512,JSON_THROW_ON_ERROR);
                if (count($rows)!==75) throw new \RuntimeException('Invalid 75-trait reference table for centre '.$centreId);
                $existingColumn=false;
                foreach($columns as $column) if(($column['key']??'')==='weight')$existingColumn=true;
                if (!$existingColumn) {
                    $insertIndex=0;
                    foreach($columns as $i=>$column)if(($column['key']??'')==='trait_number'){$insertIndex=$i+1;break;}
                    array_splice($columns,$insertIndex,0,[$columnsColumn]);
                }
                $sourceIds=[];
                foreach ($rows as &$row) {
                    $id=(int)($row['trait_number']??0);
                    if (!isset($defaultWeights[$id]) || isset($sourceIds[$id]))
                        throw new \RuntimeException('Unrecognized/duplicate trait number in centre '.$centreId);
                    $sourceIds[$id]=true;
                    if (!array_key_exists('weight',$row) || $row['weight']===null || $row['weight']==='')
                        $row['weight']=$defaultWeights[$id];
                    // Never overwrite an editable coefficient already provided by the centre.
                }
                unset($row);
                if (count($sourceIds)!==75) throw new \RuntimeException('Incomplete trait table in centre '.$centreId);
                $tableRevision=(int)$table->revision+1;
                $encodedColumns=json_encode($columns,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                $encodedRows=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                if (Schema::hasTable('report_reference_table_versions')) {
                    DB::table('report_reference_table_versions')->insertOrIgnore([
                        'reference_table_id'=>$table->id,'revision'=>$table->revision,'title'=>$table->title,
                        'columns'=>$table->columns,'rows'=>$table->rows,'created_at'=>now(),
                    ]);
                }
                DB::table('report_reference_tables')->where('id',$table->id)->update([
                    'columns'=>$encodedColumns,'rows'=>$encodedRows,'revision'=>$tableRevision,'updated_at'=>now(),
                ]);
                if (Schema::hasTable('report_reference_table_versions')) {
                    DB::table('report_reference_table_versions')->insertOrIgnore([
                        'reference_table_id'=>$table->id,'revision'=>$tableRevision,'title'=>$table->title,
                        'columns'=>$encodedColumns,'rows'=>$encodedRows,'created_at'=>now(),
                    ]);
                }
                $templates=DB::table('assessment_report_templates')->where('centre_id',$centreId)
                    ->whereIn('public_id',['a78e55e4-fe29-47bc-b532-db4080ccc713',
                        '5f2de3f4-504b-483f-a91c-648822dd17ca'])->lockForUpdate()->get();
                foreach($templates as $template) {
                    $definition=json_decode($template->definition,true,512,JSON_THROW_ON_ERROR);
                    $found=false;
                    foreach(($definition['data_tables']??[]) as &$item) {
                        if(($item['name']??'')!=='mm_traits_75')continue;
                        $found=true;
                        $tableColumns=$item['columns']??[];
                        $hasWeight=false;
                        foreach($tableColumns as $column)if(($column['key']??'')==='weight')$hasWeight=true;
                        if(!$hasWeight) {
                            $at=0;
                            foreach($tableColumns as $i=>$column)if(($column['key']??'')==='trait_number'){$at=$i+1;break;}
                            array_splice($tableColumns,$at,0,[$columnsColumn]);
                        }
                        $item['columns']=$tableColumns;
                        $tableRows=$item['rows']??[];
                        if(count($tableRows)!==75)throw new \RuntimeException('Invalid template trait table '.$template->public_id);
                        foreach($tableRows as &$r) {
                            $id=(int)($r['trait_number']??0);
                            if (!isset($defaultWeights[$id]))throw new \RuntimeException('Unknown trait in template '.$template->public_id);
                            if(!array_key_exists('weight',$r)||$r['weight']===null||$r['weight']==='') {
                                // Default from the same upgraded reference library, without destroying other template edits.
                                $libraryById=[];
                                foreach($rows as $libraryRow)$libraryById[(int)$libraryRow['trait_number']]=$libraryRow['weight'];
                                $r['weight']=$libraryById[$id];
                            }
                        }
                        unset($r);
                        $item['rows']=$tableRows;
                        $item['library_revision']=$tableRevision;
                    }
                    unset($item);
                    if(!$found)continue;
                    $script=(string)($definition['script']??'');
                    if ($script===$previous) {
                        $definition['script']=$updated;
                        unset($definition['personality_engine']['weight_formula_upgrade_pending']);
                    } elseif (str_contains($script,'const weights = [') &&
                        str_contains($script,'total = total + slots[i] * weights[i];') &&
                        str_contains($script,'(selfWeightedSum - 475) / 95') &&
                        str_contains($script,'(peopleWeightedSum - 475) / 95')) {
                        // If a counsellor customized another part of the script, patch only its old scoring fragment.
                        $script=preg_replace('/^const weights = \[[^\n]+;\n/m','// Weights now come from mm_traits_75.weight.\n',$script,1);
                        $script=str_replace('total = total + slots[i] * weights[i];','total = total + slots[i] * row.weight;',$script);
                        $script=str_replace('const selfWeightedSum = weightedSum(selfSlots);',
                            "let totalWeight = 0;\nfor (const row of traitsRef) totalWeight = totalWeight + row.weight;\nconst selfWeightedSum = weightedSum(selfSlots);",$script);
                        $script=str_replace('(selfWeightedSum - 475) / 95','(selfWeightedSum - totalWeight) / 95',$script);
                        $script=str_replace('(peopleWeightedSum - 475) / 95','(peopleWeightedSum - totalWeight) / 95',$script);
                        if(!str_contains($script,'emit("total_weight", totalWeight);'))
                            $script=str_replace('emit("self_weighted_sum", selfWeightedSum);',
                                "emit(\"total_weight\", totalWeight);\nemit(\"self_weighted_sum\", selfWeightedSum);",$script);
                        app(ReportScript::class)->compile($script);
                        $definition['script']=$script;
                        unset($definition['personality_engine']['weight_formula_upgrade_pending']);
                    } elseif(!str_contains($script,'row.weight')) {
                        // Preserve unknown custom script content, but flag the pending manual upgrade explicitly.
                        $definition['personality_engine']['weight_formula_upgrade_pending']=true;
                    }
                    $definition['published_variables']=PersonalityReportStudio446::publishedVariables();
                    $definition['personality_engine']['weight_revision']='0.44.7';
                    if (Schema::hasTable('assessment_report_template_versions'))DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$template->revision,
                        'definition'=>$template->definition,'created_by'=>$template->created_by,'created_at'=>now(),
                    ]);
                    $newDefinition=json_encode($definition,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                    $revision=(int)$template->revision+1;
                    DB::table('assessment_report_templates')->where('id',$template->id)->update([
                        'definition'=>$newDefinition,'revision'=>$revision,'updated_at'=>now(),
                    ]);
                    if (Schema::hasTable('assessment_report_template_versions'))DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$revision,
                        'definition'=>$newDefinition,'created_by'=>$template->created_by,'created_at'=>now(),
                    ]);
                }
            });
        }
    }
    public function down(): void { /* Never undo users' reference data, published reports, or custom scoring edits. */ }
};

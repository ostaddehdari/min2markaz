<?php
namespace App\Services;
use App\Models\{AssessmentAssignment,AssessmentQuestion,PrivateFile};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
class AssessmentUploadService {
 public function store(AssessmentAssignment $a,string $questionId,UploadedFile $file,int $actorId): PrivateFile {
    app(AssessmentBundleService::class)->assertUnlocked($a);
    abort_if($a->status==='submitted'||($a->expires_at&&$a->expires_at->isPast()),422,'مهلت تغییر پاسخ پایان یافته است.');
    $q=AssessmentQuestion::where('public_id',$questionId)->whereHas('section',fn($s)=>$s->where('assessment_version_id',$a->assessment_version_id))->firstOrFail();abort_unless(in_array($q->type,AssessmentFieldCatalog::uploads(),true),422);
    $s=$q->settings??[];$limit=min(10,(int)($s['max_size_mb']??5))*1024*1024;abort_if($file->getSize()>$limit,422,'حجم فایل بیش از حد مجاز است.');
    $safe=['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','mp4'=>'video/mp4','webm'=>'video/webm','mp3'=>'audio/mpeg','wav'=>'audio/x-wav','ogg'=>'audio/ogg','m4a'=>'audio/mp4','txt'=>'text/plain','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    $ext=strtolower($file->getClientOriginalExtension());abort_unless(isset($safe[$ext]),422,'نوع فایل مجاز نیست.');$mime=$file->getMimeType();$aliases=['wav'=>['audio/x-wav','audio/wav','audio/vnd.wave'],'ogg'=>['audio/ogg','video/ogg'],'webm'=>['video/webm','audio/webm']];abort_unless(in_array($mime,$aliases[$ext]??[$safe[$ext]],true),422,'محتوای فایل با پسوند تطبیق ندارد.');$kinds=['image_answer'=>['jpg','jpeg','png','webp'],'audio_answer'=>['mp3','wav','ogg','m4a','webm'],'video_answer'=>['mp4','webm']];if(isset($kinds[$q->type]))abort_unless(in_array($ext,$kinds[$q->type],true),422,'رسانه پاسخ با نوع فیلد تطبیق ندارد.');
    $accept=array_filter(array_map(fn($x)=>ltrim(trim($x),'.'),explode(',',$s['accept']??(isset($kinds[$q->type])?'.'.implode(',.',$kinds[$q->type]):'.pdf,.jpg,.jpeg,.png,.txt,.docx'))));abort_unless(in_array($ext,$accept,true),422,'پسوند فایل در تنظیمات این فیلد مجاز نیست.');
    abort_if(PrivateFile::where('description','assessment:'.$a->public_id.':'.$q->public_id)->count()>30,422,'تعداد بارگذاری این پاسخ به سقف مجاز رسیده است.');
    $path=$file->storeAs('ensha-private/assessments/'.$a->client_id,Str::uuid().'.'.$ext,'local');abort_unless($path,500);
    return PrivateFile::create(['client_id'=>$a->client_id,'uploaded_by'=>$actorId,'disk'=>'local','path'=>$path,'original_name'=>mb_substr(basename($file->getClientOriginalName()),0,200),'mime_type'=>$file->getMimeType(),'size_bytes'=>$file->getSize(),'sha256'=>hash_file('sha256',Storage::disk('local')->path($path)),'classification'=>'clinical','scan_status'=>'pending','description'=>'assessment:'.$a->public_id.':'.$q->public_id]);
 }
}

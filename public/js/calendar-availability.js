(function(root,factory){if(typeof module==='object'&&module.exports)module.exports=factory();else root.EnshaCalendarAvailability=factory();})(typeof window!=='undefined'?window:globalThis,function(){
 const iso=value=>String(value??'').slice(0,19);
 function windowFor(rows,id,start,end){start=iso(start);end=iso(end);if(!start||!end||start>=end||id===null||id===undefined)return null;return rows.find(r=>String(r.counselor_id)===String(id))?.windows?.find(w=>w.start<=start&&end<=w.end)||null;}
 function first(rows,date,id=null){let result=null;rows.forEach(r=>{if(id!==null&&String(r.counselor_id)!==String(id))return;(r.windows||[]).forEach(w=>{if(w.start.slice(0,10)!==date)return;if(!result||w.start<result.start)result={...w,counselor_id:r.counselor_id};});});return result;}
 function paint(cell,available,color){const p=cell.properties||cell;p.backColor=available?color:'#475569';p.disabled=!available;p.business=available;p.cssClass=available?'':'ensha-unavailable-cell';if(!available)p.toolTip='خارج از برنامه یا فاقد ظرفیت رزرو';}
 return {windowFor,first,paint};
});


    (function(){
        var forms=document.querySelectorAll('form.comment-form,form#commentform');
        forms.forEach(function(form){
            if(form.dataset.pzCommentsConfirm)return;
            form.dataset.pzCommentsConfirm='1';
            var fields=Array.from(form.querySelectorAll('textarea,input[type="text"],input[type="email"],input[type="url"]'));
            var initial=fields.map(function(field){return field.value;});
            var submission=null;
            form.addEventListener('submit',function(event){submission=event;});
            form.addEventListener('input',function(){submission=null;});
            form.addEventListener('change',function(){submission=null;});
            window.addEventListener('pageshow',function(){submission=null;});
            window.addEventListener('beforeunload',function(event){
                if(submission&&!submission.defaultPrevented)return;
                var changed=fields.some(function(field,index){return field.value!==initial[index];});
                var attached=Array.from(form.querySelectorAll('input[type="file"]')).some(function(field){return field.files&&field.files.length>0;});
                if(!changed&&!attached)return;
                event.preventDefault();
                event.returnValue='';
            });
        });
    })();

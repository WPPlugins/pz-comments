document.addEventListener('DOMContentLoaded',function(){

            (function(){
                var markdown=document.getElementById('pz-comments-markdown-enabled');
                var previewMode=document.getElementById('pz-comments-preview-mode');
                if(!markdown||!previewMode)return;
                function updatePreviewMode(){previewMode.disabled=!markdown.checked;}
                markdown.addEventListener('change',updatePreviewMode);
                updatePreviewMode();
            })();


            (function(){
                var button=document.getElementById('pz-comments-show-upload-key');
                var key=document.getElementById('pz-comments-upload-key');
                if(!button||!key)return;
                button.addEventListener('click',function(){
                    key.hidden=false;
                    button.setAttribute('aria-expanded','true');
                    button.hidden=true;
                    button.style.setProperty('display','none','important');
                });
            })();


        (function(){
            var saveButton=document.getElementById('pz-comments-save-top');
            if(!saveButton)return;
            document.addEventListener('keydown',function(event){
                if(!event.altKey||event.ctrlKey||event.metaKey||event.shiftKey||event.isComposing||event.key.toLowerCase()!=='s')return;
                event.preventDefault();
                if(!event.repeat&&!saveButton.disabled)saveButton.click();
            });
        })();

});
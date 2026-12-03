<?php
if (!defined('ABSPATH')) { exit; }

function pz_comments_render_markdown_preview($pz_comments_options, $form_selector, $input_selector) {
    ob_start(); ?>
    (function(){
        var form=document.querySelector(<?php echo wp_json_encode($form_selector); ?>);
        if(!form)return;
        var input=form.querySelector(<?php echo wp_json_encode($input_selector); ?>);
        if(!input)return;
        var preview=document.createElement('div');
        preview.className='pz-comments-markdown-preview';
        preview.setAttribute('role','region');
        preview.setAttribute('aria-label',<?php echo wp_json_encode(__('Markdown preview', 'pz-comments')); ?>);
        preview.setAttribute('data-placeholder',<?php echo wp_json_encode(__('Comment preview', 'pz-comments')); ?>);
        preview.contentEditable='false';
        input.insertAdjacentElement('afterend',preview);
        var toggleMode=<?php echo wp_json_encode(($pz_comments_options['preview_mode'] ?? 'always') === 'toggle'); ?>;
        if(toggleMode){
            preview.style.backgroundColor='#ffffff';
            var toolbar=document.createElement('div');
            toolbar.className='pz-comments-preview-toolbar';
            toolbar.setAttribute('role','group');
            toolbar.setAttribute('aria-label',<?php echo wp_json_encode(__('Preview mode', 'pz-comments')); ?>);
            var editButton=document.createElement('button'),previewButton=document.createElement('button');
            editButton.type=previewButton.type='button';
            editButton.textContent=<?php echo wp_json_encode(__('Edit', 'pz-comments')); ?>;
            previewButton.textContent=<?php echo wp_json_encode(__('Preview', 'pz-comments')); ?>;
            toolbar.append(editButton,previewButton);
            input.insertAdjacentElement('beforebegin',toolbar);
            function selectPreview(show){
                if(!show&&input.hidden&&!preview.hidden){
                    input.style.height=preview.getBoundingClientRect().height+'px';
                }
                if(show)update();
                input.hidden=show;
                preview.hidden=!show;
                toolbar.setAttribute('data-preview',String(show));
                editButton.setAttribute('aria-pressed',String(!show));
                previewButton.setAttribute('aria-pressed',String(show));
                if(!show){update();}
            }
            editButton.addEventListener('click',function(){selectPreview(false);input.focus();});
            previewButton.addEventListener('click',function(){selectPreview(true);});
            input.addEventListener('invalid',function(){selectPreview(false);});
            selectPreview(false);
        }
        function escapeHtml(value){return value.replace(/[&<>"']/g,function(char){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char];});}
        function inline(value){
            var tokens=[];
            value=value.replace(/(`+)(.+?)\1/g,function(all,ticks,code){
                var html='<code>'+escapeHtml(code)+'</code>';
                var key='\u0000'+tokens.length+'\u0000';tokens.push(html);return key;
            });
            value=escapeHtml(value).replace(/\*\*(.+?)\*\*|__(.+?)__|\+\+(.+?)\+\+|~~(.+?)~~|\*(.+?)\*|_(.+?)_/g,function(all,bold1,bold2,underline,del,italic1,italic2){if(bold1)return '<strong>'+bold1+'</strong>';if(bold2)return '<strong>'+bold2+'</strong>';if(underline)return '<u>'+underline+'</u>';if(del)return '<del>'+del+'</del>';return '<em>'+(italic1||italic2)+'</em>';});
            return value.replace(/\u0000(\d+)\u0000/g,function(all,index){return tokens[Number(index)]||'';});
        }
        function tableCells(line){
            var cells=line.trim().split(/(?<!\\)\|/,67);
            if(cells[0]==='')cells.shift();
            if(cells[cells.length-1]==='')cells.pop();
            return cells.map(function(cell){return cell.trim().replace(/\\\|/g,'|');});
        }
        function tableRows(rows,alignments,tag){
            var width=alignments.length,owners=[],cells=[];
            rows.forEach(function(row,r){
                owners[r]=[];
                for(var c=0;c<width;){
                    var text=row[c]||'',above=r>0?owners[r-1][c]:undefined,span,k;
                    if(text==='^'&&above!==undefined&&cells[above].column===c){
                        span=cells[above].colspan;
                        var valid=true;
                        for(k=0;k<span;k++){
                            if(owners[r-1][c+k]!==above||(row[c+k]!=='^'&&row[c+k]!=='<')){valid=false;break;}
                        }
                        if(valid){
                            cells[above].rowspan++;
                            for(k=0;k<span;k++)owners[r][c+k]=above;
                            c+=span;continue;
                        }
                    }
                    span=1;
                    while(c+span<width&&row[c+span]==='<')span++;
                    var id=cells.length;
                    cells.push({row:r,column:c,colspan:span,rowspan:1,text:text});
                    for(k=0;k<span;k++)owners[r][c+k]=id;
                    c+=span;
                }
            });
            return rows.map(function(row,r){
                var html='<tr>';
                for(var c=0;c<width;c++){
                    var cell=cells[owners[r][c]];
                    if(cell.row!==r||cell.column!==c)continue;
                    var attributes=(cell.colspan>1?' colspan="'+cell.colspan+'"':'')+(cell.rowspan>1?' rowspan="'+cell.rowspan+'"':'');
                    html+='<'+tag+attributes+' style="text-align:'+alignments[c]+'">'+inline(cell.text)+'</'+tag+'>';
                }
                return html+'</tr>';
            }).join('');
        }
        var remainingCells=10000;
        function render(source,depth){
            if(source==='')return '';
            depth=depth||0;
            if(depth>=16||source.length>262144)return '<pre>'+escapeHtml(source)+'</pre>';
            var lines=source.replace(/\r\n?/g,'\n').split('\n'),out=[],paragraph=[],i=0;
            var offsets=[],offset=0;lines.forEach(function(line){offsets.push(offset);offset+=line.length+1;});
            function flush(){if(paragraph.length){out.push('<p>'+paragraph.map(inline).join('<br>\n')+'</p>');paragraph=[];}}
            while(i<lines.length){var line=lines[i],match;
                if((match=/^\s*(`{3,})\s*$/.exec(line))){flush();var fence=match[1],code=[];i++;while(i<lines.length&&lines[i].trim()!==fence)code.push(lines[i++]);if(i<lines.length)i++;out.push('<pre><code>'+escapeHtml(code.join('\n'))+'</code></pre>');continue;}
                if((match=/^\s*:::\s*([a-zA-Z0-9_-]*)\s*$/.exec(line))){flush();var containerClass=match[1],container=[];i++;while(i<lines.length&&!/^\s*:::\s*$/.test(lines[i]))container.push(lines[i++]);if(i<lines.length)i++;out.push('<div'+(containerClass?' class="'+escapeHtml(containerClass)+'"':'')+'>'+render(container.join('\n'),depth+1)+'</div>');continue;}
                if(i+1<lines.length&&line.indexOf('|')!==-1){
                    var headers=tableCells(line),separators=tableCells(lines[i+1]);
                    if(headers.length>0&&headers.length<=64&&headers.length===separators.length&&separators.every(function(cell){return /^:?-{3,}:?$/.test(cell);})){
                        flush();
                        var alignments=separators.map(function(cell){return cell.endsWith(':')?(cell.startsWith(':')?'center':'right'):'left';});
                        var rows=[];
                        i+=2;
                        while(i<lines.length&&lines[i].trim()&&lines[i].indexOf('|')!==-1){
                            if((rows.length+2)*headers.length>Math.min(2048,remainingCells))return '<pre>'+escapeHtml(source)+'</pre>';
                            rows.push(tableCells(lines[i++]));
                        }
                        var cellCount=(rows.length+1)*headers.length;
                        if(cellCount>remainingCells)return '<pre>'+escapeHtml(source)+'</pre>';
                        remainingCells-=cellCount;
                        out.push('<div class="pz-comments-table-wrap"><table><thead>'+tableRows([headers],alignments,'th')+'</thead><tbody>'+tableRows(rows,alignments,'td')+'</tbody></table></div>');continue;
                    }
                }
                if(!line.trim()){flush();out.push('<p class="pz-comments-empty-line" data-pz-source-offset="'+offsets[i]+'"><br></p>');i++;continue;}
                if((match=/^(#{1,6})\s+(.+?)\s*#*\s*$/.exec(line))){flush();var level=match[1].length;out.push('<p class="h'+level+'">'+inline(match[2])+'</p>');i++;continue;}
                if(/^\s*(?:-{3,}|_{3,}|\*{3,})\s*$/.test(line)){flush();out.push('<hr>');i++;continue;}
                if((match=/^\s*> ?(.*)$/.exec(line))){flush();var quote=[match[1]];i++;while(i<lines.length&&(match=/^\s*> ?(.*)$/.exec(lines[i]))){quote.push(match[1]);i++;}out.push('<blockquote>'+render(quote.join('\n'),depth+1)+'</blockquote>');continue;}
                if((match=/^\s*(?:([-+*])|(\d+)[.)])\s+(.+)$/.exec(line))){flush();var tag=match[2]?'ol':'ul',items=[match[3]],next;i++;while(i<lines.length&&(next=/^\s*(?:([-+*])|(\d+)[.)])\s+(.+)$/.exec(lines[i]))&&!!next[2]===(tag==='ol')){items.push(next[3]);i++;}out.push('<'+tag+'>'+items.map(function(item){return '<li>'+inline(item)+'</li>';}).join('')+'</'+tag+'>');continue;}
                paragraph.push(line);i++;
            }
            flush();return out.join('\n');
        }
        function update(){
            if(!preview.dispatchEvent(new Event('pz-comments-preview-before-update',{cancelable:true})))return;
            remainingCells=10000;
            preview.innerHTML=render(input.value);
            preview.dispatchEvent(new Event('pz-comments-preview-updated'));
            if(toggleMode&&!input.hidden){
                preview.style.width='100%';
                preview.style.minHeight=getComputedStyle(input).minHeight;
                preview.style.height=input.getBoundingClientRect().height+'px';
            }
        }
        input.addEventListener('input',update);
        if(toggleMode&&window.ResizeObserver){new ResizeObserver(update).observe(input);}
        update();
        document.dispatchEvent(new Event('pz-comments-preview-ready'));
    })();
    <?php pz_comments_add_inline_code(ob_get_clean());
}

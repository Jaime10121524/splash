import React,{useId,useState,useRef,useLayoutEffect,useEffect} from "react";
import {createPortal} from "react-dom";
import {ChevronDown,Check} from "lucide-react";

/** Keyboard/touch accessible selector; portal stays in native dialog top layer. */
export default function SelectField({label,value,options,onChange,disabled=false}){
  const id=useId(),trigger=useRef(null),list=useRef(null);
  const [open,setOpen]=useState(false),[active,setActive]=useState(0),[position,setPosition]=useState(null);
  const current=Math.max(0,options.findIndex(o=>o.value===value));
  const show=()=>{setActive(current);setOpen(true)};
  const choose=(i)=>{if(options[i])onChange(options[i].value);setOpen(false);trigger.current?.focus()};
  useLayoutEffect(()=>{
    if(!open)return;
    const update=()=>{
      const r=trigger.current?.getBoundingClientRect();if(!r)return;
      const below=window.innerHeight-r.bottom-10,above=r.top-10;
      const upward=below<180&&above>below;
      setPosition({left:r.left,width:r.width,maxHeight:Math.max(70,Math.min(310,upward?above:below)),...(upward?{bottom:window.innerHeight-r.top+4}:{top:r.bottom+4})});
    };
    update();window.addEventListener("resize",update);window.addEventListener("scroll",update,true);
    return()=>{window.removeEventListener("resize",update);window.removeEventListener("scroll",update,true)};
  },[open]);
  useEffect(()=>{
    if(!open)return;
    const outside=e=>{if(!trigger.current?.contains(e.target)&&!list.current?.contains(e.target))setOpen(false)};
    document.addEventListener("pointerdown",outside,true);
    return()=>document.removeEventListener("pointerdown",outside,true);
  },[open]);
  useEffect(()=>{if(open)list.current?.querySelector('[data-active="true"]')?.scrollIntoView({block:"nearest"})},[open,active]);
  function keys(e){
    if(e.key==="Escape"&&open){e.preventDefault();e.stopPropagation();setOpen(false);return}
    if(e.key==="Tab"){setOpen(false);return}
    if(["ArrowDown","ArrowUp","Home","End","Enter"," "].includes(e.key)){
      e.preventDefault();if(!open){show();return}
      if(e.key==="Enter"||e.key===" "){choose(active);return}
      setActive(a=>e.key==="Home"?0:e.key==="End"?options.length-1:Math.max(0,Math.min(options.length-1,a+(e.key==="ArrowDown"?1:-1))));
    }else if(open&&e.key.length===1){
      const n=options.findIndex(o=>o.label.toLocaleLowerCase("pt-BR").startsWith(e.key.toLocaleLowerCase("pt-BR")));if(n>=0)setActive(n);
    }
  }
  const target=trigger.current?.closest("dialog")||document.body;
  return <div className="select-field">
    <button type="button" ref={trigger} role="combobox" aria-label={label} aria-haspopup="listbox" aria-expanded={open} aria-controls={open?id:undefined} aria-activedescendant={open?id+"-"+active:undefined} disabled={disabled} className={"select-trigger "+(open?"is-open":"")} onClick={()=>open?setOpen(false):show()} onKeyDown={keys}><span>{options[current]?.label??"Selecione"}</span><ChevronDown size={18}/></button>
    {open&&position&&createPortal(<div ref={list} id={id} role="listbox" aria-label={label} className="select-popover" style={position}>{options.map((o,i)=><div key={o.value} role="option" id={id+"-"+i} aria-selected={o.value===value} data-active={active===i} className="select-option" onPointerDown={e=>e.preventDefault()} onClick={()=>choose(i)}><span>{o.label}</span>{o.value===value&&<Check size={17}/>}</div>)}</div>,target)}
  </div>;
}

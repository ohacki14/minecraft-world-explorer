import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const script=readFileSync(new URL('../../public/js/minecraft-nether.js',import.meta.url),'utf8');
function simulate(player){
    let click,flights=[],heights=[],tooltip,markerOptions;
    const elements={'minecraft-map':{},'minecraft-nether-data':{textContent:JSON.stringify({regions:[{region_x:0,region_z:0}],player})},
        'map-coordinates':{},'nether-fit':{addEventListener(){}},'nether-player':{addEventListener(type,fn){click=fn;}}};
    const map={createPane(){return {style:{}};},fitBounds(){},on(){},getZoom(){return 0;},flyTo(...args){flights.push(args);}};
    const group={addTo(){return group;}};
    const L={map:()=>map,CRS:{Simple:{}},layerGroup:()=>group,latLngBounds:()=>({extend(){}}),
        rectangle:()=>group,control:{layers:()=>group},
        circleMarker(_pos,options){markerOptions=options;return {addTo(){return this;},bindTooltip(t){tooltip=t;}};}};
    const document={addEventListener(_type,fn){fn();},getElementById(id){return elements[id];}};
    const window={MinecraftNavigation:{focus:()=>false},minecraftUnderground:()=>({showPoint(){},openPoint(){},setY(y){heights.push(y);}})};
    vm.runInNewContext(script,{document,window,L});
    click?.();
    return {flights:JSON.parse(JSON.stringify(flights)),heights,tooltip,markerOptions,click};
}
const actual=simulate({x:-5,y:80,z:2,projected:false});
assert.deepEqual(actual.heights,[80]);
assert.deepEqual(actual.flights,[[[-2.5,-4.5],1,{duration:0.65}]]);
const projected=simulate({x:-2,y:null,z:2,projected:true});
assert.deepEqual(projected.heights,[]);
assert.deepEqual(projected.flights,[[[-2.5,-1.5],1,{duration:0.65}]]);
assert.match(projected.tooltip,/8:1/);
assert.equal(projected.markerOptions.dashArray,'4 3');
assert.equal(simulate(null).click,undefined);
console.log('Nether player jump tests passed');

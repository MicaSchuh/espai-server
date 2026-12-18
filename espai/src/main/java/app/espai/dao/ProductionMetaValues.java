/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.dao;

import app.espai.events.ItemChangedEvent;
import app.espai.model.ProductionMetaValue;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.enterprise.event.Event;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;
import rocks.xprs.runtime.db.DataItem;

/**
 * DAO class for productionMetaValue
 */
@Named
@ApplicationScoped
public class ProductionMetaValues extends AbstractProductionMetaValues {
  
  @Inject
  private Event<ItemChangedEvent> itemChangeEvent;
  
  @Override
  @Transactional
  public ProductionMetaValue save(ProductionMetaValue value) {
    
    ItemChangedEvent.Type type = value.getId() == null 
            ? ItemChangedEvent.Type.CREATED 
            : ItemChangedEvent.Type.UPDATED;
    
    ProductionMetaValue result = super.save(value);
    
    ItemChangedEvent changeEvent = new ItemChangedEvent(result, type);
    itemChangeEvent.fire(changeEvent);
    
    return result;
  }
  
  @Override
  @Transactional
  public void delete(DataItem value) {
    
    ItemChangedEvent changeEvent = new ItemChangedEvent(value, ItemChangedEvent.Type.DELETED);
    
    super.delete(value);
    
    itemChangeEvent.fire(changeEvent);
  }

}
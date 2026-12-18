
package app.espai.events;

import jakarta.json.bind.Jsonb;
import jakarta.json.bind.JsonbBuilder;
import rocks.xprs.runtime.db.DataItem;

/**
 *
 * @author rborowski
 */
public class ItemChangedEvent {

  private static final Jsonb JSONB = JsonbBuilder.create();
  public enum Type {CREATED, UPDATED, DELETED}

  private DataItem item;
  private Type type;

  public ItemChangedEvent() {

  }

  public ItemChangedEvent(DataItem item, Type type) {
    this.item = (DataItem) JSONB.fromJson(JSONB.toJson(item), item.getClass());
    this.type = type;
  }

  public boolean isInstanceOf(Class<? extends DataItem> clazz) {
    return item != null && clazz.isAssignableFrom(item.getClass());
  }

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the item
   */
  public DataItem getItem() {
    return item;
  }

  /**
   * @param item the item to set
   */
  public void setItem(DataItem item) {
    this.item = item;
  }
  
  /**
   * @return the type
   */
  public Type getType() {
    return type;
  }

  /**
   * @param type the type to set
   */
  public void setType(Type type) {
    this.type = type;
  }
  //</editor-fold>

}
